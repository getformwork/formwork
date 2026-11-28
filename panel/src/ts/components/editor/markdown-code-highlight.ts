import type { Node } from "prosemirror-model";
import { Plugin, PluginKey } from "prosemirror-state";
import { Decoration, DecorationSet, type EditorView } from "prosemirror-view";
import { type CodeLanguage, findCodeLanguage } from "./markdown-code-blocks";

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
 * Call a function with each code block of a document in a known language, its language and its
 * position
 */
function forEachCodeBlock(doc: Node, callback: (node: Node, language: CodeLanguage, pos: number) => void) {
    doc.descendants((node, pos) => {
        if (node.type.spec.code && node.isTextblock) {
            const language = findCodeLanguage(node.attrs.params ?? "");
            if (language) {
                callback(node, language, pos);
            }
            return false;
        }
        return !node.isTextblock;
    });
}

/**
 * Highlight the code blocks of a document, once the languages are loaded
 */
function highlight(doc: Node) {
    const decorations: Decoration[] = [];

    if (languages) {
        const { highlightCode } = languages;

        forEachCodeBlock(doc, (node, language, pos) => {
            // The text of the block starts right inside it
            const start = pos + 1;

            highlightCode(language, node.textContent, (from, to, classes) => {
                decorations.push(Decoration.inline(start + from, start + to, { class: classes }));
            });
        });
    }

    return DecorationSet.create(doc, decorations);
}

/**
 * Load the languages the first time an editor has a code block with a language, highlighting the
 * blocks again once they are loaded
 */
async function loadLanguages(view: EditorView) {
    let hasLanguage = false;
    forEachCodeBlock(view.state.doc, () => {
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
