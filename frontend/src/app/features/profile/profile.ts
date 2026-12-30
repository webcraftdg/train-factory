import { Component, inject, signal } from '@angular/core';
import { UserService } from '../../core/services/user';
import { User } from '../../core/models/user';
import { Role } from '../../core/auth/permissions';
import { RouterLink } from '@angular/router';
import { AccountDeletion } from './components/account-deletion/account-deletion';

@Component({
  imports: [RouterLink, AccountDeletion],
  selector: 'app-profile',
  styleUrl: './profile.css',
  templateUrl: './profile.html',
})
export class Profile {
  readonly userService = inject(UserService);
  readonly user = signal<User | null>(null);
  readonly loading = signal(false);
  readonly error = signal<string | null>(null);
  readonly success = signal(false);
  readonly deletionModalOpen = signal(false);
  readonly Role = Role;

  ngOnInit(): void {
    this.loadUser();
  }

  loadUser(): void {
    this.loading.set(true);
    this.error.set(null);

    this.userService.getProfil().subscribe({
      next: data => {
        this.user.set(data);
        this.loading.set(false);
      },
      error: () => {
        this.error.set('Impossible de charger le profile.');
        this.loading.set(false);
      }
    });
  }
  openDeletionModal(): void {
    this.deletionModalOpen.set(true);
  }

  closeDeletionModal(): void {
    this.deletionModalOpen.set(false);
  }

}
