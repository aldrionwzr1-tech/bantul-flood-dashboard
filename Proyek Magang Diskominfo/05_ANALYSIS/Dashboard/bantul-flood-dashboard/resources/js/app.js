import { createApp } from "vue";
import DashboardApp from "./components/DashboardApp.vue";
import "../css/app.css";

const app = createApp(DashboardApp);
app.config.errorHandler = (err, instance, info) => {
  console.error("[Vue Global Error Handler]", err, info);
};
app.mount("#dashboard-app");
