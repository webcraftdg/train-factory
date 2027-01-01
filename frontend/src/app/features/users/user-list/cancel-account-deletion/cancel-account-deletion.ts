import {
  AfterViewInit,
  Component,
  ElementRef,
  inject,
  input,
  output,
  signal,
  viewChild
} from '@angular/core';
import { HttpErrorResponse } from '@angular/common/http';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { finalize } from 'rxjs';

import { User, AccountDeletionRequest } from '../../../../core/models/user';
import { UserService } from '../../../../core/services/user';

@Component({
  selector: 'app-cancel-account-deletion',
  imports: [ReactiveFormsModule],
  templateUrl: './cancel-account-deletion.html'
})
export class CancelAccountDeletion implements AfterViewInit {
  readonly user = input.required<User>();
  readonly closed = output<void>();
  readonly completed = output<void>();

  private readonly dialog = viewChild.required<ElementRef<HTMLDialogElement>>('dialog');
  private readonly userService = inject(UserService);
  private readonly fb = inject(FormBuilder);

  readonly saving = signal(false);
  readonly error = signal<string | null>(null);

  readonly form = this.fb.nonNullable.group({
    confirmed: [false, Validators.requiredTrue]
  });

  ngAfterViewInit(): void {
    this.dialog().nativeElement.showModal();
  }

  onSubmit(): void {
    const user = this.user();
    const request = user.accountDeletionRequest;

    if (!request || this.form.invalid || this.saving()) {
      return;
    }

    const data: AccountDeletionRequest = {
      confirmed: this.form.controls.confirmed.value
    };

    this.saving.set(true);
    this.error.set(null);

    this.userService
      .cancelDeletion(user.id, request.notificationId, data)
      .pipe(finalize(() => this.saving.set(false)))
      .subscribe({
        next: () => {
          this.dialog().nativeElement.close();
          this.completed.emit();
        },
        error: (error: HttpErrorResponse) => {
          this.error.set(
            error.error?.message
              ?? 'Impossible d’annuler cette demande de suppression.'
          );
        }
      });
  }

  close(): void {
    if (!this.saving()) {
      this.dialog().nativeElement.close();
      this.closed.emit();
    }
  }

  onNativeCancel(event: Event): void {
    event.preventDefault();
    this.close();
  }
}
