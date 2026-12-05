<script setup>
import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import ducatix from './ducati-x.svg'
import wordmark from './wordmark.svg'
import './auth.css'

const page = usePage()
const recovery = computed(() => page.component !== 'Auth/Login')
</script>

<template>
  <main class="xs-auth" :class="{ 'xs-auth--recovery': recovery }">
    <!-- The Backlot apps' shared sign-in frame (X Social, Monitor, the xTap hero): lockup, tagline,
         then the Ducati X endorsement, centred in the brand column. -->
    <section class="xs-brand" aria-label="About X Social">
      <div class="xs-brand-message">
        <img :src="wordmark" alt="X Social" width="464" height="112">
        <p class="xs-tagline">Every platform. One board.</p>
      </div>
      <div class="xs-endorsement">
        <img :src="ducatix" class="xs-ducatix" alt="Ducati X" width="103" height="28">
        <span class="xs-endorsement-rule" aria-hidden="true"></span>
        <p class="xs-backlot">Backlot · Software for creators</p>
      </div>
    </section>

    <section class="xs-auth-body" aria-labelledby="xs-title">
      <div class="xs-card">
        <slot />
      </div>
    </section>
  </main>
</template>
