import type { Command } from "prosemirror-state";
import { NodeSelection, Plugin } from "prosemirror-state";
import type { EditorView } from "prosemirror-view";
import { app } from "../../services/app";
import * as icons from "../ui/icons";
import { insertImage } from "./markdown-commands";
import { HANDLE_CLASS, hasFocus, keepFocused, place } from "./markdown-handles";
import { schema } from "./markdown-schema";

/**
 * Distance of the middle of the handle from the top of the image, the same as in an empty row of a
 * table: half of its height (37px), made of the border (1px), the padding (6px and 6px) and the line
 * (24px) of a cell
 */
const HANDLE_OFFSET = 18.5;

/**
 * Delete the selected image
 */
const deleteImage: Command = (state, dispatch) => {
    const { selection } = state;

    if (!(selection instanceof NodeSelection) || selection.node.type !== schema.nodes.image) {
        return false;
    }

    dispatch?.(state.tr.deleteSelection().scrollIntoView());
    return true;
};

/**
 * Shows a handle on the left of the selected image, opening a menu to replace or delete it
 */
class ImageHandleView {
    private readonly view: EditorView;

    private readonly container: HTMLElement;

    private readonly dom: HTMLElement;

    private readonly scheduleUpdate = () => window.requestAnimationFrame(() => this.update());

    /**
     * Keep the handle and the editor focused while the focus is on the handle or on its menu
     */
    private readonly focusChanged = (event: FocusEvent) => {
        keepFocused(this.view, this.container, event);
        this.scheduleUpdate();
    };

    constructor(id: string, view: EditorView) {
        this.view = view;
        this.container = view.dom.parentElement as HTMLElement;

        const t = (key: string, defaultValue: string) => app.translation.get(key, defaultValue);

        this.dom = document.createElement("div");
        this.dom.className = `dropdown ${HANDLE_CLASS} image-handle`;
        this.dom.hidden = true;

        const button = document.createElement("button");
        button.type = "button";
        button.className = "editor-handle-button image-handle-button dropdown-button";
        button.dataset.dropdown = `dropdown-${id}-image`;
        button.ariaLabel = t("panel.editor.image", "Image");
        button.innerHTML = icons.ellipsisH;

        const menu = document.createElement("div");
        menu.className = "dropdown-menu";
        menu.id = `dropdown-${id}-image`;

        const items: [HTMLButtonElement, Command][] = [
            [this.createItem("image", t("panel.editor.image.replace", "Replace image")), insertImage],
            [this.createItem("trash", t("panel.editor.image.delete", "Delete image")), deleteImage],
        ];

        const separator = document.createElement("hr");
        separator.className = "dropdown-separator";

        menu.append(items[0][0], separator, items[1][0]);
        this.dom.append(button, menu);
        this.container.append(this.dom);

        // The editor keeps the focus, and the image its selection, until the menu is opened
        button.addEventListener("mousedown", (event) => event.preventDefault());

        menu.addEventListener("click", (event) => {
            const item = items.find(([dom]) => dom.contains(event.target as HTMLElement));

            if (item) {
                this.view.focus();
                item[1](this.view.state, this.view.dispatch, this.view);
            }
        });

        this.container.addEventListener("focusin", this.focusChanged);
        this.container.addEventListener("focusout", this.focusChanged);
        view.dom.addEventListener("scroll", this.scheduleUpdate);
        window.addEventListener("resize", this.scheduleUpdate);

        this.update();
    }

    /**
     * Create an item of the menu with an icon
     */
    private createItem(icon: keyof typeof icons, label: string) {
        const item = document.createElement("button");
        item.type = "button";
        item.className = "dropdown-item";
        // biome-ignore lint/performance/noDynamicNamespaceImportAccess: The icons of the items are given by name
        item.innerHTML = `${icons[icon]} `;
        item.append(label);
        return item;
    }

    /**
     * Place the handle at the top of the left side of the selected image, or hide it
     */
    update() {
        const { state } = this.view;
        const { selection } = state;
        const editable = this.view.props.editable ? this.view.props.editable(state) : true;
        const selected = selection instanceof NodeSelection && selection.node.type === schema.nodes.image;
        const element = editable && selected && hasFocus(this.view, this.container) ? (this.view.nodeDOM(selection.from) as HTMLElement | null) : null;

        if (!element) {
            this.dom.hidden = true;
            return;
        }

        const editorRect = this.view.dom.getBoundingClientRect();
        const rect = element.getBoundingClientRect();
        const middle = rect.top + HANDLE_OFFSET;

        // The handle scrolled out of the editor is hidden
        this.dom.hidden = middle < editorRect.top || middle > editorRect.bottom;

        // The handle is placed on whole pixels of the screen, or its border would be blurred
        place(this.container, this.dom, Math.round(rect.left), Math.round(middle));
    }

    /**
     * Remove the handle
     */
    destroy() {
        this.container.removeEventListener("focusin", this.focusChanged);
        this.container.removeEventListener("focusout", this.focusChanged);
        this.view.dom.removeEventListener("scroll", this.scheduleUpdate);
        window.removeEventListener("resize", this.scheduleUpdate);
        this.dom.remove();
    }
}

/**
 * Get the plugin showing the handle of the selected image
 *
 * @param id Id of the editor
 */
export function imageHandle(id: string) {
    return new Plugin({
        view: (view) => new ImageHandleView(id, view),
    });
}
