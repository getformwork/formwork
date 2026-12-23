import { effect, signal } from "@preact/signals-core";
import { app } from "../../services/app";
import { debounce } from "../../utils/events";
import { focusIfIdle } from "../../utils/forms";
import { $ } from "../../utils/selectors";
import { readStorage, writeStorage } from "../../utils/storage";
import { Toolbar } from "../editor/toolbar";
import { InputBase } from "./input";

/**
 * Describes the editor view used by the input
 */
interface EditorView {
    view: { dom: HTMLElement; focus(): void };
    content: string;
    editable: boolean;
    /**
     * Get the offset of the cursor in the Markdown of the content
     */
    getCursorOffset(markdown: string): number;
    /**
     * Place the cursor at an offset of the Markdown of the content
     */
    setCursorOffset(markdown: string, offset: number): void;
    /**
     * Show again the removed editor, with its state and its history, and a content, which, if
     * changed meanwhile, comes in as a single change that can be undone
     */
    show(content: string): void;
    /**
     * Remove the editor, keeping its state
     */
    destroy(): void;
}

/**
 * Get a short fingerprint of a text, to tell whether it changed
 */
function fingerprint(text: string) {
    let hash = 0;
    for (let index = 0; index < text.length; index++) {
        hash = (Math.imul(31, hash) + text.charCodeAt(index)) | 0;
    }
    return `${text.length}:${hash}`;
}

/**
 * Describes the cursor of an editor saved when the page is left
 */
interface SavedCursor {
    /**
     * Route of the page
     */
    route: string;
    /**
     * Offset of the cursor in the Markdown
     */
    offset: number;
    /**
     * Fingerprint of the Markdown, which must be the same to place the cursor again
     */
    content: string;
}

/**
 * Get the height of a textarea
 */
function getTextareaHeight(textarea: HTMLTextAreaElement): number {
    const clone = textarea.cloneNode() as HTMLTextAreaElement;
    clone.style.visibility = "hidden";
    clone.style.display = "";
    document.body.appendChild(clone);
    const height = clone.offsetHeight;
    document.body.removeChild(clone);
    return height;
}

/**
 * Holds the options of an editor input
 */
interface EditorInputOptions {
    /**
     * URI of the page the content belongs to, against which its relative URIs are resolved
     */
    baseUri: string;
    height: number;
    spellcheck: boolean;
    inputEventHandler: (value: string) => void;
}

/**
 * Provides an input with a Markdown or code editor in place of a textarea
 *
 * The editor mode is chosen with a button of the toolbar and remembered. Editors are loaded on
 * demand
 */
export class EditorInput extends InputBase<HTMLTextAreaElement> {
    /**
     * Id of the textarea
     */
    readonly id: string;

    /**
     * Options of the editor
     */
    readonly options: EditorInputOptions;

    /**
     * Whether the editor gets the focus when its form is shown
     */
    private readonly autofocus: boolean;

    /**
     * Element wrapping toolbar and editor
     */
    private container: HTMLElement;

    /**
     * Toolbar to which the editors add their buttons
     */
    private toolbar: Toolbar;

    /**
     * Current editor
     */
    private editor: EditorView | undefined;

    /**
     * Editors created for each mode, kept with their history while the other one is shown
     */
    private editors: { markdown?: EditorView; code?: EditorView } = {};

    /**
     * Promise resolved when the current editor is loaded
     */
    private editorPromise!: Promise<void>;

    /**
     * Create the editor input
     */
    constructor(textarea: HTMLTextAreaElement, options: Partial<EditorInputOptions> = {}) {
        super(textarea);

        this.id = textarea.id;

        // The attribute is given to the editors, as the textarea is hidden
        this.autofocus = textarea.hasAttribute("autofocus");
        textarea.removeAttribute("autofocus");

        // The changes are notified once the user stops typing
        const notifyChange = debounce(() => this.dispatchChange(), 500);

        const defaults: EditorInputOptions = {
            baseUri: textarea.dataset.baseUri ?? app.config.siteUri,
            height: getTextareaHeight(textarea) ?? 200,
            spellcheck: true,
            inputEventHandler: (value: string) => {
                this.element.value = value;
                notifyChange();
            },
        };

        this.options = { ...defaults, ...options };

        this.container = this.getContainer();
        this.toolbar = this.getToolbar();

        this.bindModeToggle();
        this.bindLabel();

        if (this.autofocus) {
            void this.editorPromise.then(() => {
                // The browser may have focused the textarea while the editor was loading
                this.element.blur();

                if (this.editor) {
                    focusIfIdle(this.editor.view);
                }
            });
        }

        // The cursor is placed again when the page is reloaded
        window.addEventListener("pagehide", () => this.saveCursor());
    }

    /**
     * Get the key of the cursor of the editor in the storage of the session, for the field of the form
     */
    private get cursorKey() {
        const formName = this.element.form?.dataset.form;
        return `formwork.editorCursor[${formName ? `${formName}.${this.name}` : this.name}]`;
    }

    /**
     * Save the cursor of the editor in the storage of the session
     */
    private saveCursor() {
        // Only the cursor of the focused editor is kept, the one of the others is forgotten
        if (!this.editor?.view.dom.contains(document.activeElement)) {
            writeStorage(this.cursorKey, null, "session");
            return;
        }

        const cursor: SavedCursor = {
            route: location.pathname,
            offset: this.editor.getCursorOffset(this.element.value),
            content: fingerprint(this.element.value),
        };

        writeStorage(this.cursorKey, JSON.stringify(cursor), "session");
    }

    /**
     * Place the cursor of the editor where it was when the page was left, focusing it, if it had the
     * focus in the same page with the same content
     */
    private restoreCursor() {
        const saved = readStorage(this.cursorKey, "session");

        if (!this.editor || !saved) {
            return;
        }

        try {
            const cursor = JSON.parse(saved) as SavedCursor;

            if (cursor.route === location.pathname && cursor.content === fingerprint(this.element.value)) {
                this.editor.setCursorOffset(this.element.value, cursor.offset);
                this.editor.view.focus();
            }
        } catch {
            // A value that cannot be read is left out
        }
    }

    /**
     * Get the element wrapping the textarea, creating it if the textarea has none
     */
    private getContainer() {
        const textarea = this.element;

        if ((textarea.parentNode as HTMLElement)?.classList.contains("editor-wrap")) {
            return textarea.parentNode as HTMLElement;
        }

        const container = document.createElement("div");
        container.classList.add("editor-wrap");
        textarea.parentNode?.insertBefore(container, textarea);
        container.appendChild(textarea);

        return container;
    }

    /**
     * Get the toolbar of the container, creating it with the button that switches the editor if the
     * container has none
     */
    private getToolbar() {
        const labelId = $(`label[for="${this.id}"]`)?.id;

        const existing = $<HTMLElement>(".editor-toolbar", this.container);

        if (existing) {
            return new Toolbar(existing, labelId);
        }

        const element = document.createElement("div");
        element.classList.add("editor-toolbar");
        this.container.prepend(element);

        const toolbar = new Toolbar(element, labelId);
        toolbar.add(this.createToggleButton(toolbar));

        this.options.height -= element.offsetHeight;
        this.element.style.height = `${this.options.height}px`;

        return toolbar;
    }

    /**
     * Create the button of the toolbar that switches between the Markdown and the code editor
     */
    private createToggleButton(toolbar: Toolbar) {
        const button = toolbar.createButton("markdown", app.translation.get("panel.editor.toggleMarkdown", "Toggle Markdown"));
        button.classList.add("editor-toggle-markdown");
        button.dataset.command = "toggle-markdown";
        button.disabled = this.element.disabled;

        return button;
    }

    /**
     * Show the editor of the mode remembered, and switch it with the button of the toolbar
     */
    private bindModeToggle() {
        const formName = this.element.form?.dataset.form;

        const key = formName ? `${formName}.${this.name}` : this.name;

        const mode = signal<"markdown" | "code">(readStorage(`formwork.editorMode[${key}]`) === "code" ? "code" : "markdown");

        const toggleButton = $("[data-command=toggle-markdown]", this.container) as HTMLButtonElement;

        effect(() => {
            toggleButton.classList.toggle("is-active", mode.value === "code");
            this.editorPromise = mode.value === "code" ? this.switchToCode() : this.switchToMarkdown();
        });

        toggleButton.addEventListener("click", () => {
            toggleButton.disabled = true;
            mode.value = mode.value === "code" ? "markdown" : "code";
            writeStorage(`formwork.editorMode[${key}]`, mode.value);
            void this.editorPromise.then(() => {
                this.editor?.view.focus();
                toggleButton.disabled = false;
            });
        });
    }

    /**
     * Focus the editor when the label is clicked
     */
    private bindLabel() {
        $(`label[for="${this.id}"]`)?.addEventListener("click", () => {
            void this.editorPromise.then(() => this.editor?.view.focus());
        });
    }

    /**
     * Switch to the Markdown editor
     */
    async switchToMarkdown() {
        await this.switchEditor("markdown", async () => {
            const { MarkdownView } = await import("../editor/markdown-view");

            return new MarkdownView(this.name, this.container, this.element.value, this.options.inputEventHandler, {
                editable: !(this.element.disabled || this.element.readOnly),
                placeholder: this.element.placeholder,
                baseUri: this.options.baseUri,
                toolbar: this.toolbar,
                attributes: {
                    spellcheck: this.options.spellcheck ? "true" : "false",
                    ...this.accessibilityAttributes(),
                    ...this.autofocusAttributes(),
                },
            });
        });
    }

    /**
     * Switch to the code editor
     */
    async switchToCode() {
        await this.switchEditor("code", async () => {
            const { CodeView } = await import("../editor/code-view");

            return new CodeView(this.container, this.element.value, this.options.inputEventHandler, {
                editable: !(this.element.disabled || this.element.readOnly),
                placeholder: this.element.placeholder,
                toolbar: this.toolbar,
                attributes: this.autofocusAttributes(),
            });
        });
    }

    /**
     * Replace the current editor with the one of a mode, hiding the textarea. The editor replaced is
     * removed, keeping its history, and the one of the mode is shown again if it was already created
     *
     * @param mode         Mode of the editor
     * @param createEditor Function creating the editor, which loads its code on demand
     */
    private async switchEditor(mode: "markdown" | "code", createEditor: () => Promise<EditorView>) {
        // The cursor stays at the same point of the Markdown in the editor shown
        const offset = this.editor?.getCursorOffset(this.element.value);

        this.editor?.destroy();

        const existing = this.editors[mode];

        if (existing) {
            existing.show(this.element.value);
            // The editor shown follows the input made read-only or editable while it was removed
            existing.editable = !(this.element.disabled || this.element.readOnly);
            this.editor = existing;
        } else {
            this.element.classList.add("is-loading");
            this.element.style.display = "";
            this.editor = await createEditor();
            this.editors[mode] = this.editor;
        }

        this.element.style.display = "none";
        this.element.classList.remove("is-loading");
        this.editor.view.dom.style.height = `${this.options.height}px`;

        if (offset !== undefined) {
            this.editor.setCursorOffset(this.element.value, offset);
        } else {
            this.restoreCursor();
        }
    }

    /**
     * Get the attributes that let a modal find the element of the editor to focus
     */
    private autofocusAttributes(): Record<string, string> {
        return this.autofocus ? { autofocus: "" } : {};
    }

    /**
     * Get the accessibility attributes of the editor
     */
    private accessibilityAttributes(): Record<string, string> {
        const attributes: Record<string, string> = {
            role: "textbox",
            "aria-multiline": "true",
        };

        const labelId = $(`label[for="${this.id}"]`)?.id;

        if (labelId) {
            attributes["aria-labelledby"] = labelId;
        } else if (this.element.ariaLabel) {
            attributes["aria-label"] = this.element.ariaLabel;
        }

        const describedBy = this.element.getAttribute("aria-describedby");

        if (describedBy) {
            attributes["aria-describedby"] = describedBy;
        }

        if (this.element.required) {
            attributes["aria-required"] = "true";
        }

        if (this.element.readOnly) {
            attributes["aria-readonly"] = "true";
        }

        return attributes;
    }

    /**
     * Get the content of the editor
     */
    get value(): string {
        return this.editor?.content ?? this.element.value;
    }

    /**
     * Return whether the editor is read-only
     */
    get disabled(): boolean {
        return this.editor ? !this.editor.editable : this.element.disabled;
    }

    /**
     * Make the editor read-only or editable
     */
    set disabled(value: boolean) {
        this.element.disabled = value;
        void this.editorPromise.then(() => {
            if (this.editor) {
                this.editor.editable = !value;
            }
        });
        const toggleButton = $("[data-command=toggle-markdown]", this.container) as HTMLButtonElement;
        toggleButton.disabled = value;
    }

    /**
     * Set the content of the editor
     */
    set value(value: string) {
        this.element.value = value;
        void this.editorPromise.then(() => {
            if (this.editor) {
                this.editor.content = value;
            }
        });
    }
}
