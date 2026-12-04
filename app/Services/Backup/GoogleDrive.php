<?php

namespace App\Services\Backup;

use App\Models\BackupDestination;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GoogleDrive
{
    public const SCOPE = 'https://www.googleapis.com/auth/drive.file';

    private const BASE = 'https://www.googleapis.com/drive/v3/';

    public static function configured(): bool
    {
        return (bool) (config('backup.client_id') && config('backup.client_secret') && config('backup.redirect_uri'));
    }

    private function checked(Response $response): Response
    {
        if (! $response->successful()) {
            // Never expose provider response bodies, authorization headers or OAuth codes.
            throw new RuntimeException(match ($response->status()) {
                400, 401 => 'Sambungan Google Drive tidak berlaku. Hubungkan kembali akun.',
                403 => 'Google Drive menolak unggahan. Periksa izin dan ruang penyimpanan.',
                404 => 'Tujuan Google Drive tidak ditemukan. Hubungkan kembali akun.',
                429 => 'Batas permintaan Google Drive tercapai. Coba lagi nanti.',
                default => 'Google Drive belum dapat dihubungi. Coba lagi nanti.',
            });
        }

        return $response;
    }

    public function exchange(string $code, string $verifier): array
    {
        try {
            $response = Http::asForm()->timeout(30)->post('https://oauth2.googleapis.com/token', [
                'client_id' => config('backup.client_id'), 'client_secret' => config('backup.client_secret'),
                'redirect_uri' => config('backup.redirect_uri'), 'grant_type' => 'authorization_code',
                'code' => $code, 'code_verifier' => $verifier,
            ]);
            $tokens = $this->checked($response)->json();
            if (empty($tokens['access_token']) || empty($tokens['refresh_token']) ||
                ! in_array(self::SCOPE, explode(' ', $tokens['scope'] ?? ''), true)) {
                throw new RuntimeException('Izin cadangan belum lengkap. Hubungkan kembali akun dan berikan izin Google Drive.');
            }

            return $tokens;
        } catch (ConnectionException $e) {
            throw new RuntimeException('Google Drive belum dapat dihubungi. Coba lagi nanti.');
        }
    }

    private function token(BackupDestination $destination): string
    {
        if (! $destination->connected_at || ! $destination->refresh_token) {
            throw new RuntimeException('Google Drive belum terhubung. Hubungkan akun terlebih dahulu.');
        }
        if ($destination->expires_at?->isAfter(now()->addMinute()) && $destination->access_token) {
            return $destination->access_token;
        }

        return Cache::lock('backup-google-token', 45)->block(5, function () use ($destination) {
            $destination->refresh();
            if ($destination->expires_at?->isAfter(now()->addMinute()) && $destination->access_token) {
                return $destination->access_token;
            }
            try {
                $response = Http::asForm()->timeout(30)->post('https://oauth2.googleapis.com/token', [
                    'client_id' => config('backup.client_id'), 'client_secret' => config('backup.client_secret'),
                    'grant_type' => 'refresh_token', 'refresh_token' => $destination->refresh_token,
                ]);
                if (in_array($response->status(), [400, 401], true)) {
                    $destination->update(['connected_at' => null, 'access_token' => null, 'refresh_token' => null]);
                }
                $data = $this->checked($response)->json();
                if (empty($data['access_token'])) {
                    throw new RuntimeException('Sambungan Google Drive tidak berlaku. Hubungkan kembali akun.');
                }
                $destination->update(['access_token' => $data['access_token'], 'expires_at' => now()->addSeconds($data['expires_in'] ?? 3600)]);

                return $destination->access_token;
            } catch (ConnectionException $e) {
                throw new RuntimeException('Google Drive belum dapat dihubungi. Coba lagi nanti.');
            }
        });
    }

    private function request(BackupDestination $destination, string $method, string $url, array $options = []): Response
    {
        try {
            return Http::withToken($this->token($destination))->timeout(60)->withOptions(['allow_redirects' => false])->send($method, $url, $options);
        } catch (ConnectionException $e) {
            throw new RuntimeException('Koneksi Google Drive terputus. Coba lagi.');
        }
    }

    public function account(string $token): string
    {
        try {
            $data = $this->checked(Http::withToken($token)->timeout(30)->get(self::BASE.'about', ['fields' => 'user(emailAddress)']))->json();
            if (empty($data['user']['emailAddress'])) {
                throw new RuntimeException('Identitas akun Google Drive tidak dapat diperiksa.');
            }

            return $data['user']['emailAddress'];
        } catch (ConnectionException $e) {
            throw new RuntimeException('Google Drive belum dapat dihubungi. Coba lagi nanti.');
        }
    }

    public function generateId(BackupDestination $destination): string
    {
        $data = $this->checked($this->request($destination, 'GET', self::BASE.'files/generateIds', ['query' => ['count' => 1, 'space' => 'drive', 'type' => 'files']]))->json();
        if (empty($data['ids'][0])) {
            throw new RuntimeException('Google Drive tidak dapat menyiapkan berkas.');
        }

        return $data['ids'][0];
    }

    public function inspect(BackupDestination $destination, string $id): ?array
    {
        $response = $this->request($destination, 'GET', self::BASE.'files/'.rawurlencode($id), ['query' => ['fields' => 'id,name,size,md5Checksum,trashed,mimeType,parents']]);
        if ($response->status() === 404) {
            return null;
        }

        return $this->checked($response)->json();
    }

    /** Non-trashed files in the application's destination folder, keyed by Drive ID. */
    public function inventory(BackupDestination $destination): ?array
    {
        $folder = $this->inspect($destination, $destination->folder_id);
        if (! $folder || ! empty($folder['trashed']) || ($folder['mimeType'] ?? '') !== 'application/vnd.google-apps.folder') {
            return null;
        }
        $files = [];
        $page = null;
        do {
            $data = $this->checked($this->request($destination, 'GET', self::BASE.'files', ['query' => array_filter([
                'q' => "'".str_replace(["\\", "'"], ["\\\\", "\\'"], $destination->folder_id)."' in parents and trashed = false",
                'fields' => 'nextPageToken,files(id,size,md5Checksum)', 'pageSize' => 1000, 'pageToken' => $page,
            ], fn ($value) => $value !== null)]))->json();
            foreach ($data['files'] ?? [] as $file) {
                $files[$file['id']] = $file;
            }
            $page = $data['nextPageToken'] ?? null;
        } while ($page);

        return $files;
    }

    public function folder(BackupDestination $destination): string
    {
        if ($destination->folder_id) {
            $file = $this->inspect($destination, $destination->folder_id);
            if ($file && empty($file['trashed']) && ($file['mimeType'] ?? '') === 'application/vnd.google-apps.folder') {
                return $destination->folder_id;
            }
        }
        // Keep the allocated id before creation, so a lost response cannot duplicate the folder.
        $id = $this->generateId($destination);
        $destination->update(['folder_id' => $id]);
        $this->checked($this->request($destination, 'POST', self::BASE.'files', ['json' => [
            'id' => $id, 'name' => 'MUSTIRAPI', 'mimeType' => 'application/vnd.google-apps.folder',
        ]]));

        return $id;
    }

    public function verified(BackupDestination $destination, string $id, int $size, string $md5, ?string $name = null): bool
    {
        $remote = $this->inspect($destination, $id);

        return $remote && empty($remote['trashed']) && ($name === null || ($remote['name'] ?? null) === $name) && (int) ($remote['size'] ?? -1) === $size &&
            isset($remote['md5Checksum']) && hash_equals($md5, $remote['md5Checksum']);
    }

    /** Resumable transfer in bounded 8 MiB chunks; persisted Drive id makes retries idempotent. */
    public function upload(BackupDestination $destination, string $id, string $folder, string $name, string $mime, $stream, int $size, string $md5, ?callable $heartbeat = null): void
    {
        if ($this->verified($destination, $id, $size, $md5)) {
            return;
        }
        if ($this->inspect($destination, $id)) {
            throw new RuntimeException('Berkas di Google Drive tidak sesuai checksum. Cadangan tidak dinyatakan lengkap.');
        }
        $response = $this->checked($this->request($destination, 'POST', 'https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable', [
            'headers' => ['X-Upload-Content-Type' => $mime, 'X-Upload-Content-Length' => (string) $size],
            'json' => ['id' => $id, 'name' => $name, 'mimeType' => $mime, 'parents' => [$folder]],
        ]));
        $location = $response->header('Location');
        $parts = parse_url($location ?? '');
        if (($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') !== 'www.googleapis.com' ||
            ! str_starts_with($parts['path'] ?? '', '/upload/drive/v3/files')) {
            throw new RuntimeException('Alamat unggahan Google Drive tidak valid.');
        }
        rewind($stream);
        $offset = 0;
        do {
            $chunk = $size ? fread($stream, min(8 * 1024 * 1024, $size - $offset)) : '';
            if ($chunk === false || ($size && $chunk === '')) {
                throw new RuntimeException('Berkas sumber tidak dapat dibaca.');
            }
            $length = strlen($chunk);
            $result = $this->request($destination, 'PUT', $location, [
                'headers' => ['Content-Type' => $mime, 'Content-Length' => (string) $length,
                    'Content-Range' => $size ? 'bytes '.$offset.'-'.($offset + $length - 1).'/'.$size : 'bytes */0'],
                'body' => $chunk,
            ]);
            $offset += $length;
            $heartbeat && $heartbeat();
            if ($result->status() === 308) {
                $expected = 'bytes=0-'.($offset - 1);
                if ($result->header('Range') !== $expected || $offset >= $size) {
                    throw new RuntimeException('Progres unggahan Google Drive tidak sesuai. Coba lagi.');
                }
            } else {
                $this->checked($result);
                if ($offset !== $size) {
                    throw new RuntimeException('Unggahan Google Drive belum lengkap.');
                }
            }
        } while ($offset < $size);
        if (! $this->verified($destination, $id, $size, $md5)) {
            throw new RuntimeException('Checksum hasil unggahan tidak sesuai. Coba lagi.');
        }
    }
}
