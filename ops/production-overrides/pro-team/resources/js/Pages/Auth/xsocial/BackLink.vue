<script setup>
import { inject } from 'vue'
import { Link } from '@inertiajs/vue3'
import ChevronLeft from '@/Icons/ChevronLeft.vue'

const routePrefix = inject('routePrefix')
</script>

<template>
  <div class="xs-back">
    <Link :href="route(`${routePrefix}.login`)" class="xs-link">
      <ChevronLeft aria-hidden="true" /> Back to sign in
    </Link>
  </div>
</template>
