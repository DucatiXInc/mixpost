<script setup>
import { inject } from 'vue'
import { Link } from '@inertiajs/vue3'
import ChevronLeft from '@/Icons/ChevronLeft.vue'
import mark from './mark.svg'

const routePrefix = inject('routePrefix')
</script>

<template>
  <div class="xs-back">
    <Link :href="route(`${routePrefix}.login`)" class="xs-link">
      <ChevronLeft aria-hidden="true" /> Back to sign in
    </Link>
    <img :src="mark" alt="X Social" width="28" height="28">
  </div>
</template>
