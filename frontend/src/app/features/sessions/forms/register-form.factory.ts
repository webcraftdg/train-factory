
import {
  FormArray,
  FormBuilder,
  FormGroup,
  Validators,
  AbstractControl,
  ValidationErrors
} from '@angular/forms';

import {
  User
} from '../../../core/models/user';

import {
  Registration, PlainPassword
} from '../../../core//models/registration';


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
    first: fb.nonNullable.control(plainPassword?.first ?? '', [
      Validators.required,
    ]),
    second: fb.nonNullable.control(plainPassword?.second ?? '', [
      Validators.required
    ])
  });
}
