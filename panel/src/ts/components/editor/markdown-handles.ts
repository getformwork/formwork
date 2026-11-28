import type { EditorView } from "prosemirror-view";

/**
 * Class of the handles shown over the editor, like those of the tables and of the code blocks
 */
export const HANDLE_CLASS = "editor-handle";

/**
 * Return whether a target of an event is in a handle of an editor or in its menu
 *
 * @param container Container of the editor and of its handles
 */
export function inHandles(container: HTMLElement, target: EventTarget | null) {
    return target instanceof Element && container.contains(target) && target.closest(`.${HANDLE_CLASS}`) !== null;
}

/**
 * Return whether an editor or one of its handles has the focus
 */
export function hasFocus(view: EditorView, container: HTMLElement) {
    return view.hasFocus() || inHandles(container, document.activeElement);
}

/**
 * Make the editor look focused also while the focus is on its handles or on their menus, as the
 * editor does for itself with the `focused` class of its container
 */
export function keepFocused(view: EditorView, container: HTMLElement, event: FocusEvent) {
    if (event.type === "focusin" && inHandles(container, event.target)) {
        container.classList.add("focused");
    } else if (event.type === "focusout" && inHandles(container, event.target) && !inHandles(container, event.relatedTarget) && event.relatedTarget !== view.dom) {
        container.classList.remove("focused");
    }
}

/**
 * Place an element over the editor at a point of the screen, inside the container of the editor
 */
export function place(container: HTMLElement, element: HTMLElement, x: number, y: number) {
    const containerRect = container.getBoundingClientRect();
    element.style.left = `${x - containerRect.left}px`;
    element.style.top = `${y - containerRect.top}px`;
}
