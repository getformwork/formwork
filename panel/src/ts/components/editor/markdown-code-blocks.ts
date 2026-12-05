import type { Node } from "prosemirror-model";
import type { Command, EditorState } from "prosemirror-state";

/**
 * Describes a language of the code blocks
 */
export interface CodeLanguage {
    /**
     * Name written after the backticks when the language is chosen in the editor
     */
    name: string;
    label: string;
    /**
     * Other names of the language after the backticks
     */
    aliases: string[];
}

/**
 * Languages of the code blocks that the editor highlights, in the order of their labels
 */
export const codeLanguages: CodeLanguage[] = [
    { name: "css", label: "CSS", aliases: [] },
    { name: "html", label: "HTML", aliases: ["htm"] },
    { name: "javascript", label: "JavaScript", aliases: ["js", "mjs", "cjs"] },
    { name: "json", label: "JSON", aliases: [] },
    { name: "jsx", label: "JSX", aliases: [] },
    { name: "markdown", label: "Markdown", aliases: ["md"] },
    { name: "php", label: "PHP", aliases: [] },
    { name: "tsx", label: "TSX", aliases: [] },
    { name: "typescript", label: "TypeScript", aliases: ["ts"] },
    { name: "xml", label: "XML", aliases: ["svg"] },
    { name: "yaml", label: "YAML", aliases: ["yml"] },
];

/**
 * Language of the raw HTML
 */
export const htmlLanguage = codeLanguages.find(({ name }) => name === "html") as CodeLanguage;

/**
 * Get the first word of the info string of a code block, which names its language
 */
export function getInfoWord(params: string) {
    return params.trim().split(/\s/, 1)[0] ?? "";
}

/**
 * Find the language of a code block from the info string after its backticks, like `js`, by its
 * name or alias in any case
 */
export function findCodeLanguage(params: string) {
    const word = getInfoWord(params).toLowerCase();
    return word ? (codeLanguages.find(({ name, aliases }) => name === word || aliases.includes(word)) ?? null) : null;
}

/**
 * Get the language of a code block: HTML for the blocks of raw HTML, otherwise the one named by
 * its info string
 */
export function getCodeBlockLanguage(node: Node) {
    return node.type.name === "html_block" ? htmlLanguage : findCodeLanguage(node.attrs.params ?? "");
}

/**
 * Get the code block containing the selection, with its position
 */
export function findCodeBlock(state: EditorState): { node: Node; pos: number } | null {
    const { $from, $to } = state.selection;

    // The blocks of raw HTML have no language
    if ($from.parent.type.name !== "code_block" || !$from.sameParent($to)) {
        return null;
    }

    return { node: $from.parent, pos: $from.before() };
}

/**
 * Get the command setting the language of the code block containing the selection, or removing it
 * with `null`
 *
 * The language replaces the first word of the info string, keeping the rest
 */
export function setCodeLanguage(language: CodeLanguage | null): Command {
    return (state, dispatch) => {
        const block = findCodeBlock(state);

        if (!block) {
            return false;
        }

        if (dispatch) {
            const params: string = block.node.attrs.params ?? "";
            const rest = params.trim().slice(getInfoWord(params).length).trim();
            const newParams = language ? `${language.name} ${rest}`.trim() : "";
            dispatch(state.tr.setNodeMarkup(block.pos, undefined, { ...block.node.attrs, params: newParams }));
        }

        return true;
    };
}
