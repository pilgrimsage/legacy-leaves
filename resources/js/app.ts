import "../css/app.css";
import { createApp, h, type DefineComponent } from "vue";
import { createInertiaApp } from "@inertiajs/vue3";
import Shell from "./Shell.vue";
const pages = import.meta.glob<{ default: DefineComponent }>("./Pages/*.vue", {
    eager: true,
});
createInertiaApp({
    title: (title) => title + " · Legacy Leaves",
    resolve: (name) =>
        Object.assign(pages["./Pages/" + name + ".vue"].default, {
            layout: Shell,
        }),
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .mount(el);
    },
});
