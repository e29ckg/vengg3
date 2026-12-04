import {test, beforeEach} from 'node:test'
import assert from 'node:assert/strict'
import {JSDOM} from 'jsdom'
const dom = new JSDOM('', {url: 'https://localhost/vengg3/'})
for (const key of ['window', 'localStorage', 'Event']) Object.defineProperty(globalThis, key, {value: dom.window[key], configurable: true})
const {session, sessionClient, clearSession, acceptSession, ensureSession, checkTransport} = await import('../src/services/session.js')
const api = (await import('../src/services/api.js')).default
const response = config => ({config, status: 200, statusText: 'OK', headers: {}, data: {user: {id: 'u1', role: 1, fullname: 'Test'}, csrf_token: 'a'.repeat(64)}})
beforeEach(() => { clearSession(); session.ready = false; localStorage.clear() })

test('reload recovers cookie session once without storing either credential or CSRF token', async () => {
  let calls = 0
  localStorage.setItem('token', 'legacy-secret')
  sessionClient.defaults.adapter = async config => { calls++; assert.equal(config.withCredentials, true); return response(config) }
  const [first, second] = await Promise.all([ensureSession(), ensureSession()])
  assert.equal(calls, 1)
  assert.equal(first.id, second.id)
  assert.equal(localStorage.getItem('token'), null)
  assert.equal(localStorage.getItem('role'), '1')
  assert.ok(!JSON.stringify({...localStorage}).includes('a'.repeat(64)))
})
test('mutations include CSRF header and cookies but do not send Authorization', async () => {
  acceptSession(response({}).data)
  api.defaults.adapter = async config => {
    assert.equal(config.withCredentials, true)
    assert.equal(config.headers.get('X-CSRF-Token'), 'a'.repeat(64))
    assert.equal(config.headers.get('Authorization'), undefined)
    return response(config)
  }
  await api.post('?route=admin/templates/upload', new FormData())
})
test('login does not need a previous session, and expired sessions clear UI state', async () => {
  sessionClient.defaults.adapter = async () => { throw new Error('Login must not fetch an old session') }
  api.defaults.adapter = async config => { assert.equal(config.headers.get('X-CSRF-Token'), undefined); return response(config) }
  await api.post('?route=auth/login', {username: 'user', password: 'not-persisted'})
  acceptSession(response({}).data)
  let expired = 0
  window.addEventListener('session-expired', () => { expired++ }, {once: true})
  api.defaults.adapter = async () => { const error = new Error('expired'); error.response = {status: 401}; throw error }
  await assert.rejects(api.get('?route=auth/me'))
  assert.equal(session.user, null)
  assert.equal(session.csrf, '')
  assert.equal(expired, 1)
})
test('credentials are not sent to remote HTTP or an unrelated API origin', () => {
  assert.throws(() => checkTransport({url: 'http://example.test/api/'}), /HTTPS/)
  assert.throws(() => checkTransport({url: 'https://attacker.invalid/api/'}), /origin/)
})
