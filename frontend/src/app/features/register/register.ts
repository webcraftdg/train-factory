import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { createRegistrationForm } from './forms/register-form.factory';
import { createRegistration } from './models/registration';
import { UserService } from '../../core/services/user';
import { Registration } from '../../core/models/registration';
import { HttpErrorResponse } from '@angular/common/http';
import { RouterLink } from '@angular/router';

@Component({
  imports: [ReactiveFormsModule, RouterLink],
  selector: 'app-register',
  styleUrl: './register.css',
  templateUrl: './register.html',
})
export class Register {
  private readonly fb = inject(FormBuilder);
  readonly loading = signal(false);
  readonly error = signal<string | null>(null);
  readonly success = signal(false);
  readonly form = createRegistrationForm(this.fb, createRegistration());
  readonly userService = inject(UserService);

   onSubmit(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();

      requestAnimationFrame(() => {
        const firstInvalid = document.querySelector<HTMLElement>(
          'input.ng-invalid, textarea.ng-invalid, select.ng-invalid'
        );

        firstInvalid?.scrollIntoView({
          behavior: 'smooth',
          block: 'center'
        });

        firstInvalid?.focus({ preventScroll: true });
      });
      return;
    }

    const registration = this.form.getRawValue() as Registration;
    this.loading.set(true);
    this.error.set(null);
    const request = this.userService.register(registration);

    request.subscribe({
      next: (response) => {
        this.loading.set(false);
        console.log('User register OK !!!! :', response);
        this.success.set(true);
      },
      error: (error: HttpErrorResponse) => {
        this.loading.set(false);
        let message = "Impossible d'enregistrer l'utilisateur.";
        if (error.error?.message) {
          message = error.error?.message;
        } else if (Array.isArray(error.error) === true && error.error.length > 0) {
          message = error.error[0]?.message;
        }
        this.error.set(
          message
        );
      }
    });
  }

}
