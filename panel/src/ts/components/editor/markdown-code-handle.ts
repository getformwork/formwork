import { Plugin } from "prosemirror-state";
import type { EditorView } from "prosemirror-view";
import { app } from "../../services/app";
import { type CodeLanguage, codeLanguages, findCodeBlock, findCodeLanguage, getInfoWord, setCodeLanguage } from "./markdown-code-blocks";
import { HANDLE_CLASS, hasFocus, keepFocused, place } from "./markdown-handles";

/**
 * Distance of the handle from the top and the right of the code block
 */
const HANDLE_OFFSET = 6;

/**
 * Describes an item of the menu of the handle, with its language or `null` for none
 */
interface LanguageItem {
    language: CodeLanguage | null;
    dom: HTMLButtonElement;
}

/**
 * Shows a handle on the code block of the cursor, opening a menu to choose its language
 */
class CodeHandleView {
    private readonly view: EditorView;

    private readonly container: HTMLElement;

    private readonly dom: HTMLElement;

    private readonly button: HTMLButtonElement;

    /**
     * Label of the button, with the language of the code block
     */
    private readonly label: HTMLElement;

    private readonly items: LanguageItem[];

    private readonly noneLabel: string;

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
        this.noneLabel = app.translation.get("panel.editor.code.language.none", "None");

        this.dom = document.createElement("div");
        this.dom.className = `dropdown ${HANDLE_CLASS} code-handle`;
        this.dom.hidden = true;

        this.button = document.createElement("button");
        this.button.type = "button";
        this.button.className = "editor-handle-button code-handle-button dropdown-button caret";
        this.button.dataset.dropdown = `dropdown-${id}-code-language`;
        this.button.ariaLabel = app.translation.get("panel.editor.code.language", "Language");
        this.label = document.createElement("span");
        this.button.append(this.label);

        const menu = document.createElement("div");
        // The menu stays below the code block, aligned with the handle on its right
        menu.className = "dropdown-menu dropdown-menu-end";
        menu.id = `dropdown-${id}-code-language`;

        this.items = [null, ...codeLanguages].map((language) => {
            const dom = document.createElement("button");
            dom.type = "button";
            dom.className = "dropdown-item";
            dom.textContent = language?.label ?? this.noneLabel;
            menu.append(dom);

            // The languages are apart from none
            if (!language) {
                const separator = document.createElement("hr");
                separator.className = "dropdown-separator";
                menu.append(separator);
            }

            return { language, dom };
        });

        this.dom.append(this.button, menu);
        this.container.append(this.dom);

        // The editor keeps the focus until the menu is opened
        this.button.addEventListener("mousedown", (event) => event.preventDefault());

        menu.addEventListener("click", (event) => {
            const item = this.items.find(({ dom }) => dom.contains(event.target as HTMLElement));

            if (item) {
                this.view.focus();
                setCodeLanguage(item.language)(this.view.state, this.view.dispatch);
            }
        });

        this.container.addEventListener("focusin", this.focusChanged);
        this.container.addEventListener("focusout", this.focusChanged);
        view.dom.addEventListener("scroll", this.scheduleUpdate);
        window.addEventListener("resize", this.scheduleUpdate);

        this.update();
    }

    /**
     * Place the handle at the top right corner of the code block of the cursor, or hide it
     */
    update() {
        const { state } = this.view;
        const editable = this.view.props.editable ? this.view.props.editable(state) : true;
        const block = editable && hasFocus(this.view, this.container) ? findCodeBlock(state) : null;
        const element = block ? (this.view.nodeDOM(block.pos) as HTMLElement | null) : null;

        if (!block || !element) {
            this.dom.hidden = true;
            return;
        }

        const editorRect = this.view.dom.getBoundingClientRect();
        const rect = element.getBoundingClientRect();
        const top = rect.top + HANDLE_OFFSET;

        // The handle scrolled out of the editor is hidden
        this.dom.hidden = top < editorRect.top || top > editorRect.bottom;
        place(this.container, this.dom, Math.round(rect.right - HANDLE_OFFSET), Math.round(top));

        const params: string = block.node.attrs.params ?? "";
        const language = findCodeLanguage(params);

        // An unknown language is shown as it is written
        this.label.textContent = language?.label ?? (getInfoWord(params) || this.noneLabel);

        for (const item of this.items) {
            item.dom.classList.toggle("is-active", item.language === language && (language !== null || !getInfoWord(params)));
        }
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
 * Get the plugin showing the handle choosing the language of the code blocks
 *
 * @param id Id of the editor
 */
export function codeHandle(id: string) {
    return new Plugin({
        view: (view) => new CodeHandleView(id, view),
    });
}
