import { defaultKeymap, history, historyKeymap, isolateHistory } from "@codemirror/commands";
import { markdown } from "@codemirror/lang-markdown";
import { syntaxHighlighting } from "@codemirror/language";
import { Annotation, Compartment } from "@codemirror/state";
import { dropCursor, EditorView, keymap, placeholder } from "@codemirror/view";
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
    /**
     * Attributes of the editable element
     */
    attributes?: Record<string, string>;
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
    ".cm-dropCursor": {
        borderLeft: "1px solid currentColor",
    },
});

/**
 * Configuration that makes the editor read-only
 */
const editable = new Compartment();

/**
 * Marks the changes that bring in the content changed while the editor was removed
 */
const syncAnnotation = Annotation.define<boolean>();

/**
 * Get the change turning a text into another, leaving out their common start and end
 */
function getTextChange(from: string, to: string) {
    let start = 0;
    while (start < from.length && start < to.length && from[start] === to[start]) {
        start++;
    }

    let end = 0;
    while (end < from.length - start && end < to.length - start && from[from.length - 1 - end] === to[to.length - 1 - end]) {
        end++;
    }

    return { from: start, to: from.length - end, insert: to.slice(start, to.length - end) };
}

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

    /**
     * Element the editor is added to
     */
    private readonly target: Element;

    constructor(target: Element, content: string, inputEventHandler: (content: string) => void, options: CodeViewOptions = {}) {
        this.target = target;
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
                    drop: (event, view) => {
                        // The Markdown dragged in, like the one of the files, in place of their text
                        const markdown = event.dataTransfer?.getData("text/markdown");
                        const position = markdown ? view.posAtCoords({ x: event.clientX, y: event.clientY }) : null;

                        if (!markdown || position === null) {
                            return false;
                        }

                        event.preventDefault();
                        view.dispatch({ changes: { from: position, insert: markdown }, selection: { anchor: position + markdown.length }, userEvent: "input.drop" });
                        view.focus();
                        return true;
                    },
                }),
                dropCursor(),
                EditorView.updateListener.of((update) => {
                    // The content brought in from the other editor is already the one of the input
                    if (update.docChanged && !update.transactions.some((tr) => tr.annotation(syncAnnotation))) {
                        inputEventHandler(this.content);
                    }
                }),
                editable.of(EditorView.editable.of(options.editable ?? true)),
                placeholder(options.placeholder ?? ""),
                EditorView.contentAttributes.of(options.attributes ?? {}),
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
     * Show again the removed editor, with its state and its history, and a content, which, if changed
     * meanwhile, comes in as a single change that can be undone
     */
    show(content: string) {
        this.view = new EditorView({ state: this.view.state, parent: this.target });

        if (content !== this.content) {
            this.view.dispatch({
                changes: getTextChange(this.content, content),
                annotations: [isolateHistory.of("full"), syncAnnotation.of(true)],
            });
        }
    }

    /**
     * Remove the editor
     */
    destroy() {
        this.view.destroy();
    }
}
