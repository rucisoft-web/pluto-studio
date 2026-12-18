import { createApp } from 'vue';
import { createRouter, createWebHistory } from 'vue-router';
import App from './studio/App.vue';
import { loadMe } from './studio/session';
import '../css/studio.css';
import '../css/renderer.css';

const router = createRouter({
  history: createWebHistory('/studio/'),
  routes: [
    { path: '/', component: () => import('./studio/views/Home.vue') },
    { path: '/baru', component: () => import('./studio/views/NewProject.vue') },
    { path: '/proyek/:id', component: () => import('./studio/views/ProjectView.vue') },
    { path: '/proyek/:id/editor', component: () => import('./studio/editor/Editor.vue'), meta: { full: true } },
    { path: '/versi/:id', component: () => import('./studio/views/VersionPreview.vue'), meta: { full: true } },
    { path: '/tinjauan', component: () => import('./studio/views/Reviews.vue') },
    { path: '/kurasi', component: () => import('./studio/views/Curation.vue') },
    { path: '/sekolah', component: () => import('./studio/views/Schools.vue') },
    { path: '/sekolah/:id', component: () => import('./studio/views/SchoolMembers.vue') },
    { path: '/pengguna', component: () => import('./studio/views/AdminUsers.vue') },
    { path: '/panduan', component: () => import('./studio/views/Guide.vue') },
    { path: '/profil', component: () => import('./studio/views/Profile.vue') },
    { path: '/:pathMatch(.*)*', redirect: '/' },
  ],
  scrollBehavior: () => ({ top: 0 }),
});

loadMe().finally(() => createApp(App).use(router).mount('#app'));
