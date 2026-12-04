import axios from 'axios'
import {apiOptions, checkTransport, csrfHeaders, clearSession} from './session.js'

const apiClient = axios.create(apiOptions)
apiClient.interceptors.request.use(async config => {
  checkTransport(config)
  const route = new URL(config.url || '', new URL(config.baseURL, window.location.origin)).searchParams.get('route')
  if (!['get', 'head', 'options'].includes((config.method || 'get').toLowerCase()) && route !== 'auth/login') {
    Object.assign(config.headers, await csrfHeaders())
  }
  return config
})
apiClient.interceptors.response.use(response => response, error => {
  if (error.response?.status === 401) {
    clearSession()
    window.dispatchEvent(new Event('session-expired'))
  }
  return Promise.reject(error)
})
export default apiClient
