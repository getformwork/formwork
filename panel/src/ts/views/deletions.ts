import { app } from "../services/app";
import { Modal } from "../services/modal";
import { submitPostForm } from "../utils/forms";

/**
 * Get the function of a command that deletes something, which asks for a confirmation and then
 * sends the request to the `data-action` of the clicked element, following its redirect
 *
 * @param key Translation key of the title, with the one of the message ending in `.prompt`
 */
export function confirmDeletion(key: string) {
    return async (element: HTMLElement) => {
        const confirmed = await Modal.confirm({
            title: app.translation.get(key),
            message: app.translation.get(`${key}.prompt`),
            confirmLabel: app.translation.get("panel.modal.action.delete"),
            confirmIcon: "trash",
            variant: "danger",
            triggerElement: element,
        });

        if (confirmed && element.dataset.action) {
            submitPostForm(element.dataset.action, app.config.csrfToken as string);
        }
    };
}
