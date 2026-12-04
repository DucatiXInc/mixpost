<script setup>
import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import shield from './shield.svg'
import wordmark from './wordmark.svg'
import './auth.css'

const page = usePage()
const recovery = computed(() => page.component !== 'Auth/Login')
</script>

<template>
  <main class="xs-auth" :class="{ 'xs-auth--recovery': recovery }">
    <section class="xs-brand" aria-label="About X Social">
      <p class="xs-endorsement">
        Backlot · Ducati X<span class="xs-desktop"> · Software for creators</span>
      </p>
      <div class="xs-brand-message">
        <img :src="wordmark" alt="X Social" width="414" height="101">
        <p class="xs-tagline">Every platform. One board.</p>
        <p class="xs-muted">Plan, schedule and publish to every account from one place.</p>
      </div>
    </section>

    <section class="xs-auth-body" aria-labelledby="xs-title">
      <div class="xs-card">
        <slot />
      </div>
    </section>

    <aside class="xs-address">
      <img :src="shield" alt="" width="20" height="20">
      <div>
        <p class="xs-address-label">New address</p>
        <p class="xs-muted xs-desktop">
          X Social now lives at <strong>social.ducatix.com</strong>, formerly mixpost.peachyhq.com.
          Sign in with the same account and password.
        </p>
        <p class="xs-muted xs-mobile">
          New address: social.ducatix.com, formerly mixpost.peachyhq.com. Same account, same password.
        </p>
      </div>
    </aside>
  </main>
</template>
