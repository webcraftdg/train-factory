
import {
  FormBuilder,
  FormGroup,
  Validators
} from '@angular/forms';


import {
  Registration, PlainPassword
} from '../../../core/models/registration';
import { passwordMatchValidator } from '../../../core/validators/password-match.validator';


export function createRegistrationForm(
  fb: FormBuilder,
  registration?: Registration
): FormGroup {
  return fb.group({
    email: fb.nonNullable.control(registration?.email ?? '', [
      Validators.required,
      Validators.email
    ]),
    firstname: fb.nonNullable.control(registration?.firstname ?? '', [
      Validators.required
    ]),
    lastname: fb.nonNullable.control(registration?.lastname ?? '', [
      Validators.required
    ]),
    plainOrganization: fb.nonNullable.control(registration?.plainOrganization ?? '', [
      Validators.required
    ]),
     plainPassword: createPlainPasswordForm(fb, registration?.plainPassword)
  });
}

export function createPlainPasswordForm(
  fb: FormBuilder,
  plainPassword?: PlainPassword
): FormGroup {
  return fb.group({
    first: fb.nonNullable.control(plainPassword?.first ?? '', [Validators.required, Validators.minLength(8)]),
    second: fb.nonNullable.control(plainPassword?.second ?? '', [Validators.required])
  },
  {
    validators: passwordMatchValidator
  });
}
