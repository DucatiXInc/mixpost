<script setup>
import wordmark from './wordmark.svg'
import DucatiX from './DucatiX.vue'
import './auth.css'
</script>

<template>
  <main class="xs-auth">
    <section class="xs-brand" aria-label="About X Social">
      <img :src="wordmark" alt="X Social" width="414" height="101">
      <p class="xs-tagline">Every platform. One board.</p>
      <DucatiX class="xs-desktop" />
    </section>

    <section class="xs-auth-body" aria-labelledby="xs-title">
      <div class="xs-card">
        <slot />
      </div>
    </section>

    <footer class="xs-network-footer xs-mobile">
      <DucatiX />
    </footer>
  </main>
</template>
