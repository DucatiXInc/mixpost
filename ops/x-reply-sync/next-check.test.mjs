import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { test } from 'node:test'
import { pathToFileURL } from 'node:url'

const packageDirectory = process.argv[2]
assert.ok(packageDirectory, 'Pass the staged Mixpost Pro Team package directory')
const scheduleFile = resolve(packageDirectory, 'resources/js/Components/Inbox/xReplySchedule.js')
const { nextXReplySync } = await import(pathToFileURL(scheduleFile))

test('Inbox schedule matches the production timer', () => {
  const timer = readFileSync(new URL('./mixpost-x-reply-sync.timer', import.meta.url), 'utf8')
  const [, time, zone] = timer.match(/^OnCalendar=\*-\*-\* (\S+) (\S+)$/m)
  const next = nextXReplySync(new Date('2026-12-06T19:00:00Z'))
  const clock = new Intl.DateTimeFormat('en-GB', {
    timeZone: zone, hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23'
  })
  assert.equal(clock.format(next), time)
})

test('chooses today before the tick and tomorrow at the tick', () => {
  assert.equal(nextXReplySync(new Date('2026-12-07T11:19:59Z')).toISOString(), '2026-12-07T11:20:00.000Z')
  assert.equal(nextXReplySync(new Date('2026-12-07T11:20:00Z')).toISOString(), '2026-12-08T11:20:00.000Z')
})

test('preserves 3:20 a.m. Pacific across both daylight saving changes', () => {
  assert.equal(nextXReplySync(new Date('2026-03-07T12:00:00Z')).toISOString(), '2026-03-08T10:20:00.000Z')
  assert.equal(nextXReplySync(new Date('2026-10-31T12:00:00Z')).toISOString(), '2026-11-01T11:20:00.000Z')
})
