<script setup>
import { inject, nextTick, ref } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import Envelope from '@/Icons/Envelope.vue'
import Layout from './xsocial/Layout.vue'
import BackLink from './xsocial/BackLink.vue'

defineOptions({ layout: Layout })

const routePrefix = inject('routePrefix')
const form = useForm({ email: '' })
const sent = ref(false)
const confirmation = ref(null)

function submit() {
  form.post(route(`${routePrefix}.password.email`), {
    onSuccess: async () => {
      form.reset()
      sent.value = true
      await nextTick()
      confirmation.value?.focus()
    }
  })
}
</script>

<template>
  <Head title="Reset password" />
  <BackLink v-if="!sent" />

  <template v-if="sent">
    <div ref="confirmation" class="xs-heading" tabindex="-1">
      <Envelope class="xs-confirmation-icon" aria-hidden="true" />
      <h1 id="xs-title">Check your email</h1>
      <p class="xs-muted">
        If an account matches that email, a reset link is on its way. Check your spam folder if it does
        not arrive in a few minutes.
      </p>
    </div>
    <Link :href="route(`${routePrefix}.login`)" class="xs-primary">Back to sign in</Link>
  </template>

  <template v-else>
    <header class="xs-heading">
      <h1 id="xs-title">Reset password</h1>
      <p class="xs-muted">Enter the email on your account and we will send you a link to set a new password.</p>
    </header>

    <form class="xs-form" @submit.prevent="submit">
      <div class="xs-field">
        <label for="xs-reset-email">Email</label>
        <input id="xs-reset-email" v-model="form.email" name="email" type="email" autocomplete="email"
          placeholder="you@ducatix.com" required :aria-invalid="!!form.errors.email"
          :aria-describedby="form.errors.email ? 'xs-reset-email-error' : undefined">
        <p v-if="form.errors.email" id="xs-reset-email-error" class="xs-error" role="alert">{{ form.errors.email }}</p>
      </div>
      <button class="xs-primary" type="submit" :disabled="form.processing">
        {{ form.processing ? 'Sending…' : 'Send reset link' }}
      </button>
    </form>
    <aside class="xs-message xs-recovery-note">
      <Envelope aria-hidden="true" />
      <p>If an account matches that email, we’ll send you a reset link. Check your spam folder if it doesn’t arrive.</p>
    </aside>
    <p class="xs-google-note xs-muted">
      Signed in with Google before?
      <Link :href="route(`${routePrefix}.login`)" class="xs-link">Return to sign in</Link>.
    </p>
  </template>
</template>
