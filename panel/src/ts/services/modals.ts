import { $, $$ } from "../utils/selectors";
import { Form } from "./form";
import { Modal } from "./modal";

/**
 * Create the modal of an element rendered by PHP, with its form if it has one
 */
export function createModal(element: HTMLElement) {
    const formElement = $<HTMLFormElement>("form", element);

    return new Modal(element, formElement ? new Form(formElement, { preventUnloadOnChanges: false }) : null);
}

/**
 * Collects the modals of the page, by id
 */
export class Modals {
    [id: string]: Modal;
    constructor() {
        $$(".modal").forEach((element: HTMLElement) => {
            this[element.id] = createModal(element);
        });
    }
}
