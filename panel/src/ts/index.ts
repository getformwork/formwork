/**
 * Entry point of the panel script, loaded by the PHP views
 *
 * It registers the services, the components acting on the whole page and the views, which are
 * started by `app.load()` in this order.
 *
 * The page maps this module to `formwork/panel`, so that the scripts of the plugins can import
 * the same instance of the application and the classes exported below, e.g.
 * `import { app, Notification } from "formwork/panel"`. The scripts added to the page run before
 * `app.load()`, so they can register their own components and views
 *
 * @since 2.5.0
 */

import { ColorScheme } from "./components/ui/color-scheme";
import { Dropdowns } from "./components/ui/dropdowns";
import { Navigation } from "./components/ui/navigation";
import { Notifications } from "./components/ui/notifications";
import { Sections } from "./components/ui/sections";
import { initStatisticsChart } from "./components/ui/statistics-chart";
import { Tabs } from "./components/ui/tabs";
import { Tooltips } from "./components/ui/tooltips";
import { app } from "./services/app";
import { Forms } from "./services/forms";
import { Modals } from "./services/modals";
import { Translation } from "./services/translation";
import { initBackups } from "./views/backups";
import { initDashboard } from "./views/dashboard";
import { confirmDeletion } from "./views/deletions";
import { initFileForm, initFilesView } from "./views/files";
import { initLogin } from "./views/login";
import { initLogs } from "./views/logs";
import { initDuplicatePageModal, initNewPageModal, initPagePreview, initPagesTree, initSortable } from "./views/pages";
import { initPluginToggle } from "./views/plugins";
import { initUpdates } from "./views/updates";

// The services come first: the other components use them while they start
app.service("translation", Translation);
app.service("modals", Modals);
app.service("forms", Forms);

// Behaviors of the whole page: they look for what they need in the document
app.component(Tabs);
app.component(Dropdowns);
app.component(Tooltips);
app.component(Navigation);
app.component(ColorScheme);
app.component(Notifications);
app.component(Sections);

// Views: each one starts only if the page contains the element it works on
app.view<HTMLFormElement>("[data-form=login-form]", initLogin);
app.view("[data-view=dashboard]", initDashboard);
app.view(".pages-tree", initPagesTree);
app.views(".pages-tree[data-orderable-children=true]", initSortable);
app.modal("newPageModal", initNewPageModal);
app.modal("duplicatePageModal", initDuplicatePageModal);
app.view("[data-form=page-editor-form]", initPagePreview);
app.view("[data-view=files]", initFilesView);
app.view("[data-form=file-form]", initFileForm);
app.view(".statistics-chart", initStatisticsChart);
app.view("[data-view=backups]", initBackups);
app.view("[data-view=logs]", initLogs);
app.view("#updater-component", initUpdates);
app.views<HTMLInputElement>(".plugin-status-toggle", initPluginToggle);

// Commands of the actions that delete something, asking for a confirmation before
app.command("deleteFile", confirmDeletion("panel.files.deleteFile"));
app.command("deletePage", confirmDeletion("panel.pages.deletePage"));
app.command("deleteUser", confirmDeletion("panel.users.deleteUser"));
app.command("deleteUserImage", confirmDeletion("panel.user.image.delete"));
app.command("clearLog", confirmDeletion("panel.tools.logs.clear"));

export { Notification, type NotificationType } from "./components/ui/notification";
export { Modal } from "./services/modal";
export { type PanelResponse, Request } from "./services/request";
export { app };
