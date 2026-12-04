import {reactive} from 'vue'
import axios from 'axios'

export const session = reactive({ready: false, user: null, csrf: ''})
export const apiOptions = {
  baseURL: import.meta.env?.VITE_API_BASE_URL || '/api/',
  timeout: Number(import.meta.env?.VITE_API_TIMEOUT) || 30000,
  withCredentials: true,
  headers: {'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}
}
export const sessionClient = axios.create(apiOptions)
let loading = null
const profileKeys = ['token', 'user', 'user_id', 'role', 'username', 'avatar']
if (typeof localStorage !== 'undefined') localStorage.removeItem('token')

export function checkTransport(config) {
  const page = new URL(window.location.href)
  const api = new URL(config.url || '', new URL(config.baseURL || apiOptions.baseURL, page.origin))
  const local = url => ['localhost', '127.0.0.1', '[::1]'].includes(url.hostname)
  if ((page.protocol !== 'https:' && !local(page)) || (api.protocol !== 'https:' && !local(api))) {
    throw new Error('กรุณาเปิดระบบผ่าน HTTPS ก่อนเข้าสู่ระบบ')
  }
  // Never attach an authenticated session or CSRF token to an arbitrary URL.
  const base = new URL(apiOptions.baseURL, page.origin)
  if (api.origin !== base.origin) throw new Error('Invalid API origin')
  return config
}
sessionClient.interceptors.request.use(checkTransport)

export function clearSession() {
  session.ready = true
  session.user = null
  session.csrf = ''
  for (const key of profileKeys) localStorage.removeItem(key)
}

export function acceptSession(data) {
  if (!data?.user || typeof data.csrf_token !== 'string' || !/^[a-f0-9]{64}$/.test(data.csrf_token)) {
    throw new Error('Invalid session response')
  }
  // Remove pre-migration credentials. Only display metadata remains in storage.
  localStorage.removeItem('token')
  session.ready = true
  session.user = data.user
  session.csrf = data.csrf_token
  localStorage.setItem('user_id', data.user.id)
  localStorage.setItem('role', data.user.role)
  localStorage.setItem('username', data.user.fullname || data.user.username || '')
  localStorage.setItem('avatar', data.user.avatar || '')
}

export async function ensureSession() {
  if (session.ready) return session.user
  if (!loading) {
    loading = sessionClient.get('?route=auth/me').then(response => {
      acceptSession(response.data)
      return session.user
    }).catch(error => {
      if (error.response?.status === 401) { clearSession(); return null }
      throw error
    }).finally(() => { loading = null })
  }
  return loading
}

export async function csrfHeaders() {
  await ensureSession()
  return {'X-CSRF-Token': session.csrf, 'X-Requested-With': 'XMLHttpRequest'}
}
