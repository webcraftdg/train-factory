import { Component, inject, OnInit, signal } from '@angular/core';
import { DatePipe } from '@angular/common';
import { UserService } from '../../../core/services/user';
import { User } from '../../../core/models/user';
import { RouterLink } from '@angular/router';
import { Role } from '../../../core/auth/permissions';
import { environment } from '../../../../environments/environment';
import { HttpErrorResponse } from '@angular/common/http';
import { EMPTY, catchError } from 'rxjs';
import { NotificationService } from '../../../core/services/notification';
import { CancelAccountDeletion } from './cancel-account-deletion/cancel-account-deletion';
@Component({
  imports: [RouterLink, DatePipe, CancelAccountDeletion],
  selector: 'app-user-list',
  styleUrl: './user-list.css',
  templateUrl: './user-list.html',
})
export class UserList implements OnInit
{
private readonly userService = inject(UserService);
private readonly notificationService = inject(NotificationService);
readonly users = signal<User[]>([]);
readonly loading = signal(false);
readonly error = signal<string | null>(null);
readonly deletingUserId = signal<number | null>(null);
readonly deletionError = signal<string | null>(null);
readonly userToCancel = signal<User | null>(null);

readonly trashUrl = environment.assetsBaseUrl + 'images/trash.svg';
readonly editUrl = environment.assetsBaseUrl + 'images/edit.svg';
readonly Role = Role;

  ngOnInit(): void {
    this.loadUser();
  }

  loadUser(): void {
    this.loading.set(true);
    this.error.set(null);
    this.deletionError.set(null);

    this.userService.getAll().subscribe({
      next: data => {
        this.users.set(data);
        this.loading.set(false);
      },
      error: () => {
        this.error.set('Impossible de charger un utilisateur.');
        this.loading.set(false);
      }
    });
  }

  deleteUser(user: User): void {
    if (
      user.canDelete === true
      && this.deletingUserId() === null
      && confirm(
        'Confirmez-vous la suppression définitive de '
        + user.firstname + ' ' + user.lastname + ' ?'
      )
    ) {
      this.deletingUserId.set(user.id);

      this.userService.delete(user.id).subscribe({
        next: () => {
          this.deletingUserId.set(null);
          this.refreshAfterMutation();
        },
        error: (err: HttpErrorResponse) => {
          this.deletionError.set(
            err.status >= 400 && err.status < 500
              && typeof err.error?.message === 'string'
              ? err.error.message
              : 'Impossible de supprimer cet utilisateur.'
          );

          this.deletingUserId.set(null);
        }
      });
    }
  }

  openCancellation(user: User): void {
    if (
      user.canCancelDeletion === true
      && user.accountDeletionRequest
      && this.deletingUserId() === null
      && this.userToCancel() === null
    ) {
      this.userToCancel.set(user);
    }
  }

  closeCancellation(): void {
    this.userToCancel.set(null);
  }

  onCancellationCompleted(): void {
    this.closeCancellation();
    this.refreshAfterMutation();
  }

  private refreshAfterMutation(): void {
    this.loadUser();

    // En cas d'erreur réseau, conserver le dernier compteur connu.
    this.notificationService
      .refreshPendingAccountDeletionCount()
      .pipe(catchError(() => EMPTY))
      .subscribe();
  }
}
