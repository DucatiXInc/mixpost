<script setup>
import { computed, inject, ref } from 'vue'
import { Head, Link, useForm, usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { Trans } from '@/Services/Internationalization'
import useEnterpriseConsole from '@/Composables/useEnterpriseConsole'
import Eye from '@/Icons/Eye.vue'
import EyeSlash from '@/Icons/EyeSlash.vue'
import Layout from './xsocial/Layout.vue'
import google from './xsocial/google.svg'
import apple from './xsocial/apple.svg'

defineOptions({ layout: Layout })

const props = defineProps({
  locales: { type: Array, required: true },
  isForgotPasswordEnabled: { type: Boolean, required: true },
  sso: {
    type: Object,
    default: () => ({ enabled: false, label: '', allow_password_login: true })
  }
})

const routePrefix = inject('routePrefix')
const page = usePage()
const i18n = useI18n()
const { enterpriseConsole } = useEnterpriseConsole()
const form = useForm({ email: '', password: '', remember: false })
const showPassword = ref(false)
const passwordEnabled = computed(() => !props.sso.enabled || props.sso.allow_password_login)
const isGoogle = computed(() => /^google$/i.test(props.sso.label.trim()))
// Sign in with Apple is X Social's own route beside the package's single OIDC provider; the server
// shares its start URL only when Apple is configured (XSocialAppleSignIn::boot).
const appleUrl = computed(() => page.props.xsocialApple || null)
const hasProvider = computed(() => props.sso.enabled || !!appleUrl.value)

function submit() {
  form.post(route(`${routePrefix}.login`), {
    onSuccess: () => {
      const locale = page.props.mixpost.settings.locale
      Trans.changeLocale(i18n, locale, props.locales.find(item => item.long === locale)?.direction || 'ltr')
    },
    onFinish: () => {
      form.reset('password')
      showPassword.value = false
    }
  })
}
</script>

<template>
  <Head title="Sign in" />

  <header class="xs-heading">
    <h1 id="xs-title">Sign in</h1>
    <p class="xs-muted">Welcome back. Pick up where you left off.</p>
  </header>

  <p v-if="page.props.flash?.error" class="xs-message xs-error" role="alert">{{ page.props.flash.error }}</p>
  <p v-if="page.props.flash?.success" class="xs-message" role="status">{{ page.props.flash.success }}</p>

  <a v-if="sso.enabled" :href="route(`${routePrefix}.sso.redirect`)" class="xs-provider">
    <img v-if="isGoogle" :src="google" alt="" width="20" height="20">
    Continue with {{ sso.label }}
  </a>
  <a v-if="appleUrl" :href="appleUrl" class="xs-provider">
    <img :src="apple" alt="" width="20" height="20">
    Continue with Apple
  </a>
  <div v-if="hasProvider && passwordEnabled" class="xs-divider">or</div>

  <form v-if="passwordEnabled" class="xs-form" @submit.prevent="submit">
    <div class="xs-field">
      <label for="xs-email">Email</label>
      <input id="xs-email" v-model="form.email" name="email" type="email" autocomplete="username"
        placeholder="you@ducatix.com" required :aria-invalid="!!form.errors.email"
        :aria-describedby="form.errors.email ? 'xs-email-error' : undefined">
      <p v-if="form.errors.email" id="xs-email-error" class="xs-error" role="alert">{{ form.errors.email }}</p>
    </div>

    <div class="xs-field">
      <div class="xs-field-heading">
        <label for="xs-password">Password</label>
        <Link v-if="isForgotPasswordEnabled" :href="route(`${routePrefix}.password.request`)" class="xs-link">
          Forgot password?
        </Link>
      </div>
      <div class="xs-password">
        <input id="xs-password" v-model="form.password" name="password" :type="showPassword ? 'text' : 'password'"
          autocomplete="current-password" placeholder="Password" required :aria-invalid="!!form.errors.password"
          :aria-describedby="form.errors.password ? 'xs-password-error' : undefined">
        <button type="button" :aria-label="showPassword ? 'Hide password' : 'Show password'"
          @click="showPassword = !showPassword">
          <component :is="showPassword ? EyeSlash : Eye" aria-hidden="true" />
        </button>
      </div>
      <p v-if="form.errors.password" id="xs-password-error" class="xs-error" role="alert">{{ form.errors.password }}</p>
    </div>

    <label class="xs-remember">
      <input v-model="form.remember" type="checkbox" name="remember">
      Keep me signed in
    </label>

    <button type="submit" class="xs-primary" :disabled="form.processing">
      {{ form.processing ? 'Signing in…' : 'Sign in' }}
    </button>
  </form>

  <footer class="xs-footer">
    <a v-if="enterpriseConsole?.registration_url" :href="enterpriseConsole?.registration_url" class="xs-link">
      Register for an account
    </a>
    <p v-else>Need access? Ask your Ducati X admin for an invite.</p>
    <nav aria-label="Legal">
      <a href="/pages/privacy">Privacy</a>
      <a href="/pages/terms">Terms</a>
      <a href="/pages/data-deletion">Data deletion</a>
    </nav>
  </footer>
</template>
