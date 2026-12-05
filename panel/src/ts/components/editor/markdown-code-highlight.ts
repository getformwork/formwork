import type { Node } from "prosemirror-model";
import { Plugin, PluginKey } from "prosemirror-state";
import { Decoration, DecorationSet, type EditorView } from "prosemirror-view";
import { type CodeLanguage, getCodeBlockLanguage, htmlLanguage } from "./markdown-code-blocks";

/**
 * Module highlighting the languages, loaded with CodeMirror only when a code block has one
 */
type Languages = typeof import("./markdown-code-languages");

/**
 * Key of the plugin highlighting the code blocks, whose transactions with it as meta highlight
 * them again once the languages are loaded
 */
const codeHighlightKey = new PluginKey<DecorationSet>("codeHighlight");

/**
 * Loaded module of the languages, shared by the editors
 */
let languages: Languages | null = null;

/**
 * Loading of the module of the languages
 */
let loadingLanguages: Promise<Languages> | null = null;

/**
 * Call a function with each piece of code of a document in a known language, with the language
 * and the position where it starts: the code blocks, and the inline raw HTML
 */
function forEachCode(doc: Node, callback: (code: string, language: CodeLanguage, start: number) => void) {
    doc.descendants((node, pos) => {
        if (node.type.spec.code && node.isTextblock) {
            const language = getCodeBlockLanguage(node);
            if (language) {
                // The text of the block starts right inside it
                callback(node.textContent, language, pos + 1);
            }
            return false;
        }
        if (node.isText && node.text && node.marks.some((mark) => mark.type.name === "html")) {
            callback(node.text, htmlLanguage, pos);
        }
        return true;
    });
}

/**
 * Highlight the code of a document, once the languages are loaded
 */
function highlight(doc: Node) {
    const decorations: Decoration[] = [];

    forEachCode(doc, (code, language, start) => {
        languages?.highlightCode(language, code, (from, to, classes) => {
            decorations.push(Decoration.inline(start + from, start + to, { class: classes }));
        });
    });

    return DecorationSet.create(doc, decorations);
}

/**
 * Load the languages the first time an editor has a code block with a language, highlighting the
 * blocks again once they are loaded
 */
async function loadLanguages(view: EditorView) {
    let hasLanguage = false;
    forEachCode(view.state.doc, () => {
        hasLanguage = true;
    });

    if (languages || !hasLanguage) {
        return;
    }

    loadingLanguages ??= import("./markdown-code-languages");

    try {
        languages = await loadingLanguages;
    } catch {
        // The languages are loaded again when the document changes
        loadingLanguages = null;
        return;
    }

    if (!view.isDestroyed) {
        view.dispatch(view.state.tr.setMeta(codeHighlightKey, true).setMeta("addToHistory", false));
    }
}

/**
 * Get the plugin highlighting the code blocks in the language given after their backticks, loading
 * the languages the first time a block has one
 */
export function codeHighlight() {
    return new Plugin<DecorationSet>({
        key: codeHighlightKey,
        state: {
            init: (_config, state) => highlight(state.doc),
            apply(tr, decorations) {
                return tr.docChanged || tr.getMeta(codeHighlightKey) ? highlight(tr.doc) : decorations;
            },
        },
        props: {
            decorations: (state) => codeHighlightKey.getState(state),
        },
        view(view) {
            void loadLanguages(view);

            return {
                update(view, previousState) {
                    if (view.state.doc !== previousState.doc) {
                        void loadLanguages(view);
                    }
                },
            };
        },
    });
}
