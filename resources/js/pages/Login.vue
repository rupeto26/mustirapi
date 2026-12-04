<script setup>
import { onMounted, ref } from "vue";
import { useRoute, useRouter } from "vue-router";
import { ArrowRight, ChartNoAxesColumnIncreasing, Eye, EyeOff, FolderOpen, LockKeyhole, Search, ShieldCheck, UserRound } from "lucide-vue-next";
import { api, session } from "../api";
import { notify } from "../stores/notice";
import cityLogo from "../../images/logo-pemkot-bekasi.png";
import districtLogo from "../../images/logo-kelurahan-mustikasari.svg";
import office from "../../images/login-mustikasari.webp";

const route = useRoute();
const router = useRouter();
const username = ref("");
const password = ref("");
const showPassword = ref(false);
const error = ref("");
const busy = ref(false);

onMounted(() => {
    if (session.message) notify("error", session.message);
});

async function submit() {
    if (busy.value) return;
    busy.value = true;
    error.value = "";
    try {
        await api("/csrf");
        const data = await api("/login", {
            method: "POST",
            body: JSON.stringify({ username: username.value, password: password.value }),
        });
        session.user = data.user;
        session.permissions = data.permissions;
        session.message = "";
        const next = String(route.query.redirect || "/dashboard");
        router.push(next.startsWith("/") && !next.startsWith("//") && next !== "/login" ? next : "/dashboard");
    } catch (e) {
        error.value = Object.values(e.errors || {}).flat()[0] || e.message;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <main class="mustirapi-login">
        <img class="office" :src="office" alt="" fetchpriority="high" />

        <header class="civic-brand">
            <div class="city">
                <img :src="cityLogo" alt="" width="50" height="57" />
                <span>Pemerintah<br />Kota Bekasi</span>
            </div>
            <div class="city district">
                <img :src="districtLogo" alt="" width="50" height="57" />
                <span>Kelurahan<br />Mustikasari</span>
            </div>
        </header>

        <section class="login-content" aria-labelledby="login-title">
            <div class="identity">
                <div class="wordmark">
                    <div class="brand-icon"><FolderOpen :size="44" aria-hidden="true" /></div>
                    <div>
                        <p class="brand-name">MUSTI<span>RAPI</span></p>
                        <p class="tagline">Mustikasari Tertib Rapi Arsip</p>
                    </div>
                </div>
                <p class="product-description">Sistem Pengelolaan Arsip Digital</p>
                <p class="jurisdiction">Kelurahan Mustikasari · Kecamatan Mustikajaya · Kota Bekasi</p>
            </div>

            <form class="account-form" @submit.prevent="submit">
                <h1 id="login-title">Masuk ke Akun</h1>
                <p class="form-help">Masukkan nama pengguna dan kata sandi Anda.</p>

                <div class="login-input">
                    <label class="visually-hidden" for="username">Nama pengguna</label>
                    <UserRound class="input-icon" aria-hidden="true" />
                    <input id="username" v-model="username" name="username" autocomplete="username" autocapitalize="none" placeholder="Nama pengguna" required />
                </div>
                <div class="login-input">
                    <label class="visually-hidden" for="password">Kata sandi</label>
                    <LockKeyhole class="input-icon" aria-hidden="true" />
                    <input id="password" v-model="password" name="password" :type="showPassword ? 'text' : 'password'" autocomplete="current-password" placeholder="Kata sandi" required />
                    <button type="button" class="password-toggle" :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Lihat kata sandi'" @click="showPassword = !showPassword">
                        <Eye v-if="showPassword" aria-hidden="true" />
                        <EyeOff v-else aria-hidden="true" />
                    </button>
                </div>
                <p v-if="error" class="login-error" role="alert">{{ error }}</p>
                <button class="login-submit" type="submit" :disabled="busy">
                    {{ busy ? "Memproses…" : "Masuk" }}
                    <span v-if="!busy" class="submit-arrow"><ArrowRight :size="18" aria-hidden="true" /></span>
                </button>
            </form>

            <ul class="login-benefits" aria-label="Manfaat Mustirapi">
                <li><FolderOpen aria-hidden="true" /><span>Arsip Tertata</span></li>
                <li><Search aria-hidden="true" /><span>Mudah Dicari</span></li>
                <li><ShieldCheck aria-hidden="true" /><span>Aman &amp; Terpercaya</span></li>
                <li><ChartNoAxesColumnIncreasing aria-hidden="true" /><span>Terukur &amp; Akuntabel</span></li>
            </ul>
        </section>
        <div class="login-wave" aria-hidden="true"></div>
    </main>
</template>

<style scoped>
.mustirapi-login {
    --navy: #102e58;
    --ink: #122745;
    --gold: #a9610e;
    --light-gold: #ffdc65;
    position: relative;
    isolation: isolate;
    display: grid;
    grid-template-columns: minmax(0, 46fr) minmax(0, 54fr);
    grid-template-rows: auto 1fr;
    min-height: 100vh;
    min-height: 100svh;
    padding: clamp(12px, 3svh, 36px) clamp(24px, 5vw, 88px) clamp(34px, 6svh, 72px);
    max-width: none;
    overflow: hidden;
    background: radial-gradient(ellipse at 20% 32%, #b4daf8, transparent 50%), linear-gradient(142deg, #f9fcff 45%, #fff 66%, #e9f2fc);
    color: var(--ink);
    font-family: "DM Sans Variable", sans-serif;
}

.office {
    position: absolute;
    z-index: -1;
    left: 0;
    bottom: 0;
    width: 57%;
    height: 88%;
    object-fit: cover;
    object-position: left top;
    mask-image: linear-gradient(90deg, #000 70%, transparent), linear-gradient(0deg, transparent, #000 16%, #000 76%, transparent);
    mask-composite: intersect;
}

.civic-brand {
    grid-column: 1 / -1;
    display: flex;
    align-items: center;
    width: fit-content;
    gap: clamp(10px, 1.5vw, 24px);
    font-size: 14px;
    font-weight: 800;
    line-height: 1.15;
    text-transform: uppercase;
}

.civic-brand > .district {
    padding-left: clamp(10px, 1.5vw, 24px);
    border-left: 1px solid #a5b7ce;
}

.city {
    display: flex;
    gap: 10px;
    align-items: center;
}

.city img {
    width: clamp(28px, 4vw, 52px);
    height: auto;
}

.city.district img { height: clamp(30px, 4.4vw, 50px); }

.login-content {
    grid-column: 2;
    align-self: center;
    justify-self: end;
    width: min(100%, 700px);
    min-width: 0;
    margin-top: clamp(10px, 2svh, 26px);
}

.identity {
    margin-bottom: clamp(12px, 2svh, 26px);
    text-align: center;
}

.wordmark {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: clamp(10px, 1.5vw, 24px);
    color: var(--navy);
}

.brand-icon {
    display: grid;
    place-items: center;
    flex: none;
    width: clamp(42px, min(6vw, 11svh), 90px);
    aspect-ratio: 1;
    border-radius: 26%;
    background: linear-gradient(145deg, #204e89, #0b254b);
    color: #fff;
    transform: rotate(-7deg);
}

.brand-icon svg { width: 58%; height: auto; }

.brand-name {
    margin: 0;
    font-size: clamp(32px, 5vw, 64px);
    line-height: .98;
    letter-spacing: -.04em;
    font-weight: 850;
    font-style: italic;
    white-space: nowrap;
}

.brand-name span { color: var(--gold); }

.tagline {
    display: block;
    margin: 7px 0 0;
    padding: 5px 10px;
    border-radius: 30px;
    color: #fff;
    background: var(--navy);
    font-size: 14px;
    font-weight: 800;
    line-height: 1.25;
    text-transform: uppercase;
    white-space: nowrap;
}

.product-description {
    margin: clamp(8px, 1.8svh, 18px) 0 3px;
    color: var(--navy);
    font-size: 24px;
    font-weight: 650;
    letter-spacing: -.02em;
}

.jurisdiction { margin: 0; font-size: 14px; line-height: 1.4; }

.account-form {
    display: grid;
    gap: clamp(8px, 1.6svh, 16px);
    padding: clamp(12px, 2.7svh, 30px) clamp(18px, 4vw, 64px);
    border-radius: 24px;
    border: 1px solid #e6cf91;
    background: #fff;
    box-shadow: 0 12px 36px #102e581b;
}

.account-form h1 {
    margin: 0;
    text-align: center;
    color: var(--navy);
    font-size: 32px;
    font-weight: 700;
    letter-spacing: -.025em;
    line-height: 1.25;
}

.account-form h1::after {
    content: "";
    display: block;
    width: 76px;
    height: 5px;
    margin: 9px auto 0;
    border-radius: 6px;
    background: linear-gradient(90deg, var(--light-gold), #be7c1b);
}

.form-help { margin: 0; text-align: center; font-size: 16px; line-height: 1.375; }

.login-input { position: relative; }
.input-icon {
    position: absolute;
    top: 50%;
    left: 16px;
    transform: translateY(-50%);
    color: var(--navy);
    pointer-events: none;
}

.login-input input {
    width: 100%;
    min-height: clamp(44px, 6.5svh, 54px);
    padding: 10px 48px 10px 53px;
    margin: 0;
    border: 1px solid #9daaba;
    border-radius: 12px;
    background: #fcfdff;
    color: var(--ink);
    font: inherit;
    font-size: 16px;
    line-height: 1.375;
}

.login-input input::placeholder { color: #4e6077; opacity: 1; }

.password-toggle {
    position: absolute;
    top: 50%;
    right: 4px;
    transform: translateY(-50%);
    display: grid;
    place-items: center;
    width: 44px;
    height: 44px;
    padding: 0;
    border: 0;
    border-radius: 8px;
    background: transparent;
    color: #405675;
    cursor: pointer;
}

.password-toggle:hover { background: #eaf2fd; }

.login-submit {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 13px;
    min-height: clamp(44px, 6.5svh, 54px);
    margin-top: 3px;
    padding: 8px 18px;
    border: 0;
    border-radius: 12px;
    background: linear-gradient(118deg, #1a4581, #10294f);
    color: #fff;
    font: inherit;
    font-size: 16px;
    line-height: 1.375;
    font-weight: 700;
    cursor: pointer;
}

.login-submit:hover { background: #183c70; }
.login-submit:disabled { opacity: .75; cursor: wait; }

.submit-arrow {
    display: grid;
    place-items: center;
    width: 28px;
    height: 28px;
    border-radius: 50%;
    background: var(--light-gold);
    color: var(--navy);
}

.account-form :is(input, button):focus-visible { outline: 2px solid #215c9a; outline-offset: 2px; }
.login-error { margin: 0; color: #9e2020; font-size: 14px; }

.login-benefits {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    margin: clamp(10px, 2.4svh, 26px) 0 0;
    padding: 0;
    list-style: none;
    text-align: center;
}

.login-benefits li {
    display: grid;
    justify-items: center;
    align-content: start;
    gap: 7px;
    padding: 0 6px;
    font-size: 14px;
    font-weight: 800;
    line-height: 1.15;
}
.login-benefits li + li { border-left: 1px solid #bac9d9; }
.login-benefits svg { width: clamp(22px, 2.5vw, 36px); height: auto; color: var(--gold); }
.login-benefits span { max-width: 13ch; }

.login-wave {
    position: absolute;
    z-index: -1;
    inset: auto -9% -115px;
    height: 165px;
    border-radius: 45% 58% 0 0 / 30% 50% 0 0;
    background: linear-gradient(180deg, #edba47 0, var(--light-gold) 13px, #183f78 14px, #10294f);
    transform: rotate(-2deg);
}

@media (max-width: 860px) {
    .mustirapi-login { grid-template-columns: 1fr; padding: clamp(10px, 2.4svh, 20px) 20px clamp(34px, 6svh, 58px); }
    .office { width: 100%; height: 50%; opacity: .35; mask-image: linear-gradient(0deg, transparent, #000 16%, transparent); }
    .civic-brand { justify-self: center; }
    .login-content { grid-column: 1; justify-self: center; width: min(100%, 520px); }
    .brand-name { font-size: clamp(32px, 9vw, 48px); }
    .tagline { font-size: 12px; }
    .civic-brand { font-size: 12px; }
    .product-description { font-size: 20px; }
    .account-form h1 { font-size: 24px; }
    .login-benefits li { font-size: 12px; }
    .account-form { border-radius: 18px; }
}

@media (max-height: 820px) {
    .mustirapi-login { padding-top: 14px; padding-bottom: 32px; }
    .city img { width: clamp(28px, 4vw, 40px); }
    .login-content { margin-top: 8px; }
    .identity { margin-bottom: 12px; }
    .brand-icon { width: clamp(40px, min(6vw, 9svh), 74px); }
    .account-form { gap: 9px; padding-block: 14px; }
    .login-benefits { margin-top: 12px; }
    .login-benefits svg { width: 24px; }
}

@media (max-width: 480px) and (max-height: 650px) {
    .login-benefits { display: none; }
}

@media (max-height: 560px) {
    .login-benefits { display: none; }
    .login-wave { bottom: -140px; }
    .mustirapi-login { padding-bottom: 20px; }
}

@media (max-height: 420px) {
    .mustirapi-login { padding-top: 8px; padding-bottom: 12px; }
    .identity .product-description, .identity .jurisdiction { display: none; }
    .account-form h1::after, .form-help { display: none; }
}
</style>
