import { createApp } from 'vue'
import App from './App.vue'
import router from './router'
import {clearSession} from './services/session'

import 'bootstrap/dist/css/bootstrap.min.css'
import 'bootstrap/dist/js/bootstrap.bundle.min.js' 

const app = createApp(App)
window.addEventListener('session-expired', () => { if (router.currentRoute.value.path !== '/login') router.replace('/login') })
window.addEventListener('storage', event => {
  if (event.key === 'user_id' && event.newValue === null) {
    clearSession()
    router.replace('/login')
  }
})
app.use(router)
app.mount('#app')
