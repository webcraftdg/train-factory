
import {
  FormBuilder,
  FormGroup,
  Validators
} from '@angular/forms';


import {
  Registration, PlainPassword
} from '../../core/models/registration';
import { passwordMatchValidator } from '../../core/validators/password-match.validator';
import { UserFormMode } from '../../core/models/user-form-mode';
import { UserFormData } from '../../core/models/user-form';


export function createUserForm(
  fb: FormBuilder,
  mode: UserFormMode,
  data?:UserFormData,
  isAdministration: boolean = false,
  isSuperAdmin: boolean = false
): FormGroup {
  const form:FormGroup = fb.group({
    email: fb.nonNullable.control(
      {
        value: data?.email ?? '',
        disabled:mode === UserFormMode.EDIT
      }, [
      Validators.required,
      Validators.email
    ]),
    firstname: fb.nonNullable.control(data?.firstname ?? '', [
      Validators.required
    ]),
    lastname: fb.nonNullable.control(data?.lastname ?? '', [
      Validators.required
    ])
  });
  switch(mode) {
    case UserFormMode.REGISTER:
        form.addControl('plainOrganization', fb.control(''));
        break;
    case UserFormMode.CREATE:
      if (isSuperAdmin === true || isAdministration === true) {
          form.addControl('role',
            fb.nonNullable.control(data?.role ?? '', [Validators.required])
          );
      }
       if (isSuperAdmin === true) {
          form.addControl('organization', fb.control<number | null>(null));
          form.addControl('plainOrganization', fb.control(''));
      }
      break;
    case UserFormMode.EDIT:
        if (isSuperAdmin === true || isAdministration === true) {
          form.addControl('role',
            fb.nonNullable.control(data?.role ?? '', [Validators.required])
          );
          form.addControl('active',
            fb.nonNullable.control(data?.active ?? '', [Validators.required])
          );
        }
        if (isSuperAdmin === true) {
          form.addControl('organization',
            fb.control<number | null>(data?.organization?.id ?? null)
          );
          form.addControl('plainOrganization', fb.control(''));
        }
      break;
  }
  form.addControl('plainPassword',createPlainPasswordForm(fb, data?.plainPassword, mode !== UserFormMode.EDIT));

  return form;
}

export function createPlainPasswordForm(
    fb: FormBuilder,
    plainPassword?: PlainPassword,
    required: boolean = true
): FormGroup {

    return fb.group({
        first: fb.nonNullable.control(
            plainPassword?.first ?? '',
            required
                ? [Validators.required, Validators.minLength(8)]
                : [Validators.minLength(8)]
        ),
        second: fb.nonNullable.control(
            plainPassword?.second ?? '',
            required ? [Validators.required] : []
        )
    }, {
        validators: passwordMatchValidator
    });
}
