import { Component, input, signal } from '@angular/core';
import { FormControl, ReactiveFormsModule } from '@angular/forms';

@Component({
    selector: 'app-password-input',
    imports: [ReactiveFormsModule],
    templateUrl: './password-input.html',
})
export class PasswordInputComponent {

    readonly control = input.required<FormControl>();
    readonly inputId = input.required<string>();
    readonly autocomplete = input<string>('new-password');
    readonly placeholder = input<string>('');
    readonly inputClass = input<string>('');

    readonly visible = signal(false);

    toggleVisibility(): void {
        this.visible.update(value => !value);
    }
}
