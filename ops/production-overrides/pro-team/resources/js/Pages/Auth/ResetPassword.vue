<script setup>
import { inject } from 'vue'
import { Head, useForm, usePage } from '@inertiajs/vue3'
import Layout from './xsocial/Layout.vue'
import BackLink from './xsocial/BackLink.vue'

defineOptions({ layout: Layout })

const props = defineProps({ token: { type: String, required: true } })
const routePrefix = inject('routePrefix')
const page = usePage()
const email = new URL(page.url, window.location.origin).searchParams.get('email') ?? ''
const form = useForm({ token: props.token, email, password: '', password_confirmation: '' })

const fields = [
  { name: 'email', label: 'Email', type: 'email', autocomplete: 'username' },
  { name: 'password', label: 'New password', type: 'password', autocomplete: 'new-password' },
  { name: 'password_confirmation', label: 'Confirm new password', type: 'password', autocomplete: 'new-password' }
]

function submit() {
  form.post(route(`${routePrefix}.password.store`), {
    onFinish: () => form.reset('password', 'password_confirmation')
  })
}
</script>

<template>
  <Head title="Set a new password" />
  <BackLink />

  <header class="xs-heading">
    <h1 id="xs-title">Set a new password</h1>
    <p class="xs-muted">Choose a new password for your X Social account.</p>
  </header>

  <form class="xs-form" @submit.prevent="submit">
    <p v-if="form.errors.token" class="xs-error" role="alert">{{ form.errors.token }}</p>
    <div v-for="field in fields" :key="field.name" class="xs-field">
      <label :for="`xs-${field.name}`">{{ field.label }}</label>
      <input :id="`xs-${field.name}`" v-model="form[field.name]" :name="field.name" :type="field.type"
        :autocomplete="field.autocomplete" required :aria-invalid="!!form.errors[field.name]"
        :aria-describedby="form.errors[field.name] ? `xs-${field.name}-error` : undefined">
      <p v-if="form.errors[field.name]" :id="`xs-${field.name}-error`" class="xs-error" role="alert">
        {{ form.errors[field.name] }}
      </p>
    </div>
    <button class="xs-primary" type="submit" :disabled="form.processing">
      {{ form.processing ? 'Saving…' : 'Set new password' }}
    </button>
  </form>
</template>
