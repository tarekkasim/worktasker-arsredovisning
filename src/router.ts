import { createRouter, createWebHashHistory } from "vue-router";
import PageMain from "@/pages/PageMain.vue";
import PageAbout from "@/pages/PageAbout.vue";

const routes = [
  { path: "/", component: PageMain },
  { path: "/om", component: PageAbout },
  { path: "/licens", redirect: "/om" },
  { path: "/laddaupp", redirect: "/" },
];

export const router = createRouter({
  history: createWebHashHistory(),
  routes,
});
