import { createRouter, createWebHashHistory } from "vue-router";
import PageMain from "@/pages/PageMain.vue";
import PageAbout from "@/pages/PageAbout.vue";
import PageLicense from "@/pages/PageLicense.vue";

const routes = [
  { path: "/", component: PageMain },
  { path: "/om", component: PageAbout },
  { path: "/licens", component: PageLicense },
  { path: "/laddaupp", redirect: "/" },
];

export const router = createRouter({
  history: createWebHashHistory(),
  routes,
});
