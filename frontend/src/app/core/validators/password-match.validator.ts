import { AbstractControl, ValidationErrors } from '@angular/forms';

export function passwordMatchValidator(
    control: AbstractControl
): ValidationErrors | null {

    const first = control.get('first')?.value;
    const second = control.get('second')?.value;

    return first === second
        ? null
        : { passwordMismatch: true };
}
