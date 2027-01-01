import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['dialog', 'confirmation', 'submit'];

    open() {
        this.confirmationTarget.checked = false;
        this.sync();

        if (!this.dialogTarget.open) {
            this.dialogTarget.showModal();
        }
    }

    close() {
        this.dialogTarget.close();
    }

    sync() {
        this.submitTarget.disabled = !this.confirmationTarget.checked;
    }

    submit(event) {
        if (!this.confirmationTarget.checked) {
            event.preventDefault();
            return;
        }

        this.submitTarget.disabled = true;
    }
}
