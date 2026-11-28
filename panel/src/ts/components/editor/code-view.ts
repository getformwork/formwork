import { defaultKeymap, history, historyKeymap } from "@codemirror/commands";
import { markdown } from "@codemirror/lang-markdown";
import { syntaxHighlighting } from "@codemirror/language";
import { Compartment } from "@codemirror/state";
import { EditorView, keymap, placeholder } from "@codemirror/view";
import { codeHighlighter } from "./code-highlighter";
import { menuPlugin } from "./code-menu";
import type { Toolbar } from "./toolbar";

/**
 * Holds the options of the code editor
 */
interface CodeViewOptions {
    editable?: boolean;
    placeholder?: string;
    /**
     * Toolbar to which the buttons of the editor are added
     */
    toolbar?: Toolbar;
}

/**
 * Theme of the editor
 */
const theme = EditorView.theme({
    "&": {
        color: "var(--color-base-100)",
        backgroundColor: "var(--color-base-900)",
    },
    ".cm-content": {
        padding: "1rem",
        fontSize: "0.875rem",
        fontFamily: '"SFMono-Regular", "SF Mono", "Cascadia Mono", "Liberation Mono", "Menlo", "Consolas", monospace',
        lineHeight: "1.5",
    },
    "&.cm-focused": {
        outline: "none",
    },
    "&.cm-selectionBackground": {
        backgroundColor: "var(--color-selection)",
    },
});

/**
 * Configuration that makes the editor read-only
 */
const editable = new Compartment();

/**
 * Wraps the code editor (CodeMirror)
 *
 * The handler is called with the content every time it changes
 */
export class CodeView {
    /**
     * CodeMirror view
     */
    view: EditorView;

    constructor(target: Element, content: string, inputEventHandler: (content: string) => void, options: CodeViewOptions = {}) {
        this.view = new EditorView({
            doc: content,
            extensions: [
                EditorView.lineWrapping,
                history(),
                syntaxHighlighting(codeHighlighter),
                markdown(),
                options.toolbar ? menuPlugin(options.toolbar) : [],
                theme,
                keymap.of([...defaultKeymap, ...historyKeymap]),
                EditorView.domEventHandlers({
                    focus: () => target.classList.add("focused"),
                    blur: () => target.classList.remove("focused"),
                }),
                EditorView.updateListener.of((update) => {
                    if (update.docChanged) {
                        inputEventHandler(this.content);
                    }
                }),
                editable.of(EditorView.editable.of(options.editable ?? true)),
                placeholder(options.placeholder ?? ""),
            ],
            parent: target,
        });
    }

    /**
     * Get the content of the editor
     */
    get content() {
        return this.view.state.doc.toString();
    }

    /**
     * Set the content of the editor
     */
    set content(value: string) {
        this.view.dispatch({
            changes: { from: 0, to: this.view.state.doc.length, insert: value },
        });
    }

    /**
     * Get the offset of the cursor in the content
     */
    getCursorOffset() {
        return this.view.state.selection.main.head;
    }

    /**
     * Place the cursor at an offset of the content, scrolling the editor to show it in its middle
     */
    setCursorOffset(_content: string, offset: number) {
        const anchor = Math.min(offset, this.view.state.doc.length);
        this.view.dispatch({ selection: { anchor }, effects: EditorView.scrollIntoView(anchor, { y: "center" }) });
    }

    /**
     * Return whether the editor is editable
     */
    get editable() {
        return this.view.state.facet(EditorView.editable);
    }

    /**
     * Make the editor editable or read-only
     */
    set editable(value: boolean) {
        this.view.dispatch({
            effects: editable.reconfigure(EditorView.editable.of(value)),
        });
    }

    /**
     * Focus the editor
     */
    focus() {
        this.view.focus();
    }

    /**
     * Remove the editor
     */
    destroy() {
        this.view.destroy();
    }
}
