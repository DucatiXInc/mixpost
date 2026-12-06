<script setup>
import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import ducatix from './ducati-x.svg'
import wordmark from './xsocial-wordmark.svg'
import Landing from './Landing.vue'
import './auth.css'

// Sign-in is the signed-out home page (Social-Home board, Dec 5): the frame is the hero, with the
// intro under the tagline, and the landing follows it. Forgot and reset password keep the plain frame.
const page = usePage()
const isHome = computed(() => /(^|\/)Login$/.test(page.component || ''))
</script>

<template>
  <main class="xs-auth-page">
    <div class="xs-auth" :class="{ 'xs-auth--home': isHome }">
      <!-- The Backlot apps' shared sign-in frame (X Social, Monitor, the xTap hero): lockup, tagline,
           then the Ducati X endorsement, centred in the brand column. -->
      <section class="xs-brand" aria-label="About X Social">
        <div class="xs-brand-message">
          <img :src="wordmark" alt="X Social" width="464" height="112">
          <p class="xs-tagline">Every platform. One board.</p>
          <p v-if="isHome" class="xs-intro">
            Plan, schedule and publish to every account from one place. Write a post once, shape it for each
            platform, and see the whole week on one calendar.
          </p>
        </div>
        <div class="xs-endorsement">
          <img :src="ducatix" class="xs-ducatix" alt="Ducati X" width="103" height="28">
          <span class="xs-endorsement-rule" aria-hidden="true"></span>
          <p class="xs-backlot">Backlot · Software for creators</p>
        </div>
      </section>

      <section id="signin" class="xs-auth-body" aria-labelledby="xs-title">
        <div class="xs-card">
          <slot />
        </div>
      </section>
    </div>
    <Landing v-if="isHome" />
  </main>
</template>
