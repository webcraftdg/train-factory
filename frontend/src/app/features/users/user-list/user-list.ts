import { Component, inject, OnInit, signal } from '@angular/core';
import { DatePipe } from '@angular/common';
import { UserService } from '../../../core/services/user';
import { User } from '../../../core/models/user';
import { RouterLink } from '@angular/router';
import { Role } from '../../../core/auth/permissions';
import { environment } from '../../../../environments/environment';
import { HttpErrorResponse } from '@angular/common/http';
@Component({
  imports: [RouterLink, DatePipe],
  selector: 'app-user-list',
  styleUrl: './user-list.css',
  templateUrl: './user-list.html',
})
export class UserList implements OnInit
{
private readonly userService = inject(UserService);
readonly users = signal<User[]>([]);
readonly loading = signal(false);
readonly error = signal<string | null>(null);
readonly deletingUserId = signal<number | null>(null);
readonly deletionError = signal<string | null>(null);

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
          this.loadUser();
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
}
