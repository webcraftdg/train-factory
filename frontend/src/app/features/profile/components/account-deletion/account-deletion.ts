import { Component, inject, input, output, signal } from '@angular/core';
import {
  FormBuilder,
  ReactiveFormsModule,
  Validators
} from '@angular/forms';

import { User, AccountDeletionRequest } from '../../../../core/models/user';
import { Role } from '../../../../core/auth/permissions';
import { UserService } from '../../../../core/services/user';
import { Auth } from '../../../../core/auth/auth';
import { Router } from '@angular/router';
import { HttpErrorResponse } from '@angular/common/http';
import { catchError, finalize, of, switchMap } from 'rxjs';

@Component({
  selector: 'app-account-deletion',
  imports: [ReactiveFormsModule],
  templateUrl: './account-deletion.html',
  styleUrl: './account-deletion.css'
})
export class AccountDeletion {

  readonly user = input.required<User>();
  readonly closed = output<void>();

  private readonly fb = inject(FormBuilder);

  readonly deletionSaving = signal(false);
  readonly deletionError = signal<string | null>(null);

  private readonly userService = inject(UserService);
  private readonly auth = inject(Auth);
  private readonly router = inject(Router);

  readonly deletionSuccess = signal(false);

  readonly deletionForm = this.fb.nonNullable.group({
    confirmed: [false, Validators.requiredTrue],
    deleteOrganization: [false],
    deleteOrganizationUsers: [false]
  });

  onSubmit(): void {
    if (this.deletionForm.invalid || this.deletionSaving()) {
      return;
    }
    this.deletionSaving.set(true);
    this.deletionError.set(null);

    const data: AccountDeletionRequest =
      this.deletionForm.getRawValue();

    data.deleteOrganization =
      this.canDeleteOrganization() && data.deleteOrganization;

    data.deleteOrganizationUsers =
      data.deleteOrganization && data.deleteOrganizationUsers;

    this.userService.requestDeletion(this.user().id, data)
      .pipe(
        switchMap(() => {
          this.auth.clearAuthentication();

          return this.auth.logout().pipe(
            catchError(() => of(null))
          );
        }),
        finalize(() => this.deletionSaving.set(false))
      )
      .subscribe({
        next: () => {
          this.deletionSuccess.set(true);
        },
        error: (error: HttpErrorResponse) => {
          this.deletionError.set(
            error.error?.message
            ?? error.error?.[0]?.message
            ?? 'Impossible de transmettre votre demande.'
          );
        }
      });
  }

  canDeleteOrganization(): boolean {
    const user = this.user();

    return user.roles.includes(Role.ADMIN)
      && !user.roles.includes(Role.SUPER_ADMIN)
      && user.organization !== null;
  }

  onDeleteOrganizationChange(): void {
    if (!this.deletionForm.controls.deleteOrganization.value) {
      this.deletionForm.controls.deleteOrganizationUsers.setValue(false);
    }
  }

  closeDeletionModal(): void {
    if (!this.deletionSaving()) {
      this.closed.emit();

      if (this.deletionSuccess()) {
        void this.router.navigateByUrl('/login', {
          replaceUrl: true
        });
      }
    }
  }
}
