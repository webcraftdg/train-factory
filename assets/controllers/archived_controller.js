import { Controller } from '@hotwired/stimulus';
import * as Turbo from '@hotwired/turbo';
/*
 * This is an example Stimulus controller!
 *
 * Any element with a data-controller="hello" attribute will cause
 * this controller to be executed. The name "hello" comes from the filename:
 * hello_controller.js -> "hello"
 *
 * Delete this file or adapt it for your use!
 */
export default class extends Controller {

    static values = {
        contextName:String,
        textWarning:String,
    }

   confirmDelete(event) {
        if(!this.textWarningValue) {
            this.textWarningValue = 'Attention, cet élément sera archivé : ';
        }
        if (!confirm(this.textWarningValue+this.contextNameValue+' !')) {
                event.preventDefault();
        }
    }
}
