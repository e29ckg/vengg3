import { createRouter, createWebHistory } from 'vue-router'
import LoginView from '../views/LoginView.vue'
import {ensureSession} from '../services/session'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    { path: '/admin/document-templates', name: 'document-templates', component: () => import('../views/admin/DocumentTemplatesView.vue'), meta: { requiresAuth: true, roles: [9] } },
    { path: '/admin/program-update', name: 'program-update', component: () => import('../views/admin/ProgramUpdateView.vue'), meta: { requiresAuth: true, roles: [9] } },
    { 
      path: '/', 
      redirect: '/login' 
    },
    { 
      path: '/login', 
      name: 'login', 
      component: LoginView ,
      meta: { guestOnly: true }
    },
    { 
      path: '/home', 
      name: 'home', 
      component: () => import('../views/HomeView.vue'), meta: {requiresAuth: true}
    },
    { 
      path: '/admin/users', 
      name: 'admin-users', 
      component: () => import('../views/UserManagementView.vue'),
      meta: { requiresAuth: true, roles: [9] } 
    },
    {
      path: '/admin/settings/system',
      name: 'SystemSettings',
      component: () => import('../views/admin/SystemSettingsView.vue'),
      meta: { requiresAuth: true, roles: [9] } 
    },
    {
      path: '/admin/settings/agency',
      name: 'AgencySettings',
      component: () => import('../views/admin/AgencySettingsView.vue'),
      meta: { requiresAuth: true, roles: [9] } 
    },
    {
      path: '/admin/settings/google-calendar',
      name: 'GoogleCalendarSettings',
      component: () => import('../views/admin/GoogleCalendarSettingsView.vue'),
      meta: { requiresAuth: true, roles: [9] } 
    },
    {
      path: '/admin/settings/telegram',
      name: 'TelegramSettings',
      component: () => import('../views/admin/TelegramSettingsView.vue'),
      meta: { requiresAuth: true, roles: [9] } 
    },
    {
      path: '/admin/logs',
      name: 'system-logs',
      component: () => import('../views/admin/SystemLogsView.vue'),
      meta: { requiresAuth: true, roles: [9] } // ให้เฉพาะแอดมินเข้าได้
    },
    { 
      path: '/director/ven-settings', 
      name: 'ven-settings', 
      component: () => import('../views/VenSettingView.vue') ,
      meta: { requiresAuth: true, roles: [2, 9] } // 🌟 เติมสิทธิ์
    },
    { 
      path: '/director/commands', 
      name: 'commands', 
      component: () => import('../views/VenCommandView.vue'), 
      meta: { requiresAuth: true, roles: [2, 9] } // 🌟 เติมสิทธิ์
    },
    { 
      path: '/director/schedule', 
      name: 'schedule', 
      component: () => import('../views/VenScheduleView.vue'), 
      meta: { requiresAuth: true , hideFooter: true, roles: [2, 9]} // 🌟 เติมสิทธิ์
    },
    {
      path: '/director/schedule-list',
      name: 'ven-schedule-list',
      component: () => import('../views/VenScheduleListView.vue'),
      meta: { requiresAuth: true, roles: [2, 9] } // 🌟 เติมสิทธิ์
    },
    {
      path: '/report/personal',
      name: 'personal-report',
      component: () => import('../views/PersonalReportView.vue'),
      meta: { requiresAuth: true, roles: [2, 9] }
    },
    {
      path: '/director/approvals',
      name: 'ven-approvals',
      component: () => import('../views/VenApproveView.vue'),
      meta: { requiresAuth: true, roles: [2, 9] }
    },
    {
        path: '/staff/swap',
        name: 'staff-swap',
        redirect: '/home',
        meta: { requiresAuth: true } // พนักงานทั่วไปเข้าได้
    },
    {
      path: '/finance/report',
      name: 'finance-report',
      component: () => import('../views/FinanceReportView.vue'),
      meta: { requiresAuth: true , roles: [3, 9] }
    },
    {
      path: '/user/history',
      name: 'ven-history',
      component: () => import('../views/VenChangeHistoryView.vue'),
      meta: { requiresAuth: true } // พนักงานทั่วไปเข้าได้
    },
    {
      path: '/profile',
      name: 'profile',
      component: () => import('../views/ProfileView.vue'),
      meta: { requiresAuth: true } // พนักงานทั่วไปเข้าได้
    },
    {
      path: '/admin/options',
      name: 'options',
      component: () => import('../views/AdminOptionsView.vue'),
      meta: { requiresAuth: true, roles: [9] } // 🌟 เติมสิทธิ์ (เดิมลืมใส่)
    },
    {
      path: '/manual',
      name: 'manual',
      component: () => import('../views/UserManualView.vue')
    },
    {
      path: '/:pathMatch(.*)*',
      name: 'not-found',
      component: () => import('../views/NotFoundView.vue')
    }
  ]
})

router.beforeEach(async to => {
  let user
  try { user = await ensureSession() }
  catch { return to.name === 'login' ? true : {path: '/login'} }
  if (to.meta.requiresAuth && !user) return '/login'
  if (to.meta.guestOnly && user) return '/home'
  if (to.meta.roles?.length && !to.meta.roles.includes(Number(user?.role))) return '/home'
  return true
})

export default router
