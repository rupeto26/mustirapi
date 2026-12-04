// Run ONLY on an isolated installation with the explicitly supplied test accounts.
import { request, chromium } from '@playwright/test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
const baseURL=process.env.CPANEL_TEST_URL;
if(!baseURL || !/^http:\/\/127\.0\.0\.1:803[567]$/.test(baseURL))throw new Error('Use the isolated local cPanel test instance on port 8035, 8036, or 8037.');
const client=await request.newContext({baseURL});
let csrf=(await (await client.get('/api/csrf')).json()).csrf_token;
const login=await client.post('/api/login',{headers:{'X-CSRF-TOKEN':csrf,'Accept':'application/json'},data:{username:'admin',password:'BrowserTest12345'}});
assert.equal(login.status(),200);csrf=(await login.json()).csrf_token;
const headers={'X-CSRF-TOKEN':csrf,'Accept':'application/json'};
if(process.env.RESTORE_CHECK!=='1'){
 const lookups=await (await client.get('/api/lookups')).json();
 const type=lookups.categories.flatMap(c=>c.types).find(t=>t.name==='Nota Dinas');
 const fieldRes=await client.post('/api/manage/fields',{headers,data:{archive_type_id:type.id,key:'lampiran_restore',label:'Lampiran bukti pemulihan',type:'file',required:true,active:true,sort_order:0}});
 assert.equal(fieldRes.status(),201);const field=(await fieldRes.json()).data;
 const pdf=Buffer.from('%PDF-1.4\n1 0 obj<</Type /Catalog>>endobj\n%%EOF');
 const png=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jP1sAAAAASUVORK5CYII=','base64');
 const upload=await client.post('/api/archives',{headers,multipart:{title:'Bukti uji pemulihan',archive_type_id:String(type.id),year:'2026',keywords:'verifikasi-pemulihan',description:'Fixture pengujian terisolasi; bukan dokumen operasional.','files[]':{name:'bukti.pdf',mimeType:'application/pdf',buffer:pdf},[`metadata_files[${field.id}]`]:{name:'lampiran.png',mimeType:'image/png',buffer:png}}});
 assert.equal(upload.status(),201,await upload.text());
 for(const role of ['Pelaksana','Pelihat'])assert.equal((await client.post('/api/manage/users',{headers,data:{name:role+' Pengujian',username:role.toLowerCase(),password:'BrowserTest12345',role,active:true}})).status(),201);
}
const found=await (await client.get('/api/archives?q=verifikasi-pemulihan')).json();assert.equal(found.total,1);
const id=found.data[0].id;const detail=await (await client.get('/api/archives/'+id)).json();assert.equal(detail.archive.title,'Bukti uji pemulihan');
const files=detail.archive.versions.flatMap(v=>v.files);assert.equal(files.length,2);
for(const f of files){const r=await client.get('/files/'+f.id+'/download');assert.equal(r.status(),200);const body=await r.body();assert.equal(body.length,f.size);assert.equal((await client.get('/files/'+f.id+'/preview')).status(),200);}
for(const path of ['/.env','/vendor/autoload.php','/storage/logs/laravel.log','/backups/backup.zip'])assert.ok([403,404].includes((await client.get(path)).status()),path);
const unknown=await client.get('/api/not-real');assert.equal(unknown.status(),404);assert.ok(unknown.headers()['content-type'].includes('application/json'));
const browser=await chromium.launch();const page=await browser.newPage({viewport:{width:1440,height:1000}});const errors=[];page.on('pageerror',e=>errors.push(e.message));
await page.goto(baseURL+'/login');await page.getByRole('button', {name:'Buka kolom Username'}).click();await page.getByLabel('Username').fill('admin');await page.getByRole('button', {name:'Buka kolom Kata sandi'}).click();await page.getByLabel('Kata sandi',{exact:true}).fill('BrowserTest12345');await page.getByRole('button',{name:'Masuk'}).click();await page.getByRole('heading',{name:'Dashboard',exact:true}).waitFor();
await page.goto(baseURL+'/arsip/'+id);await page.getByRole('heading',{name:'Bukti uji pemulihan',exact:true}).waitFor();await page.reload();await page.getByRole('heading',{name:'Bukti uji pemulihan',exact:true}).waitFor();
await page.getByRole('button',{name:'Preview',exact:true}).first().click();await page.getByRole('dialog',{name:'Preview dokumen'}).waitFor();await page.getByRole('button',{name:'Tutup preview'}).click();
fs.mkdirSync('.runtime/evidence',{recursive:true});await page.screenshot({path:'.runtime/evidence/'+(process.env.RESTORE_CHECK==='1'?'restored':'cpanel')+'-detail.png',fullPage:true});assert.deepEqual(errors,[]);await browser.close();await client.dispose();console.log('PASS: Apache/PHP production package, login, upload or restore, private files, metadata attachment, deep link, preview, and private-path protection.');
