import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import test from 'node:test'
import vm from 'node:vm'

const layout = readFileSync(new URL('../app.blade.php', import.meta.url), 'utf8')
const script = [...layout.matchAll(/<script>([\s\S]*?)<\/script>/g)].map((match) => match[1])
    .find((source) => source.includes('G-8SEC67R345'))

function open(address, referrer = '') {
    const listeners = []
    const document = { referrer, title: 'Sign in - X Social', addEventListener: (name, run) => name === 'inertia:navigate' && listeners.push(run) }
    const window = { location: new URL(address) }
    const context = vm.createContext({ window, document, URL, URLSearchParams, Date })
    Object.defineProperty(context, 'dataLayer', { get: () => window.dataLayer })
    vm.runInContext(script, context)
    return {
        go: (url) => listeners.forEach((run) => run({ detail: { page: { url } } })),
        views: () => window.dataLayer.map((entry) => [...entry]).filter((entry) => entry[1] === 'page_view').map((entry) => entry[2]),
        sent: () => JSON.stringify(window.dataLayer.map((entry) => [...entry])),
    }
}

test('the first page is counted once', () => {
    const page = open('https://social.backlotx.com/')
    page.go('/')
    assert.equal(page.views().length, 1)
    assert.equal(page.views()[0].page_title, 'Sign in - X Social')
})

test('moving to another page counts, refreshing the same page does not', () => {
    const page = open('https://social.backlotx.com/')
    page.go('/')
    page.go('/mixpost/calendar')
    page.go('/mixpost/calendar?page=2')
    page.go('/')
    assert.deepEqual([...page.views().map((view) => view.page_path)], ['/', '/mixpost/calendar', '/'])
})

test('emails, codes and private links never reach Google', () => {
    const token = 'a1b2c3d4e5f6a7b8c9d0e1f2'
    const page = open(`https://social.backlotx.com/reset-password/${token}?email=someone%40example.com`, `https://social.backlotx.com/x/${token}?code=secret`)
    page.go(`/reset-password/${token}?email=someone%40example.com&utm_source=someone%40example.com`)
    page.go('/people/someone@example.com')
    for (const secret of [token, 'someone', 'secret']) assert.ok(!page.sent().includes(secret), secret)
    assert.equal(page.views()[0].page_location, 'https://social.backlotx.com/reset-password/id')
})

test('campaign tags are kept', () => {
    const page = open('https://social.backlotx.com/?utm_source=newsletter&code=1')
    page.go('/?utm_source=newsletter&code=1')
    assert.equal(page.views()[0].page_location, 'https://social.backlotx.com/?utm_source=newsletter')
})
