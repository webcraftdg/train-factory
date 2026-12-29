import { Component, inject, signal, computed, effect} from '@angular/core';
import { Router, RouterLink, RouterLinkActive} from '@angular/router';
import { Auth } from '../../../core/auth/auth';
import { Permissions } from '../../../core/auth/permissions';
import { environment } from '../../../../environments/environment';
import { NotificationService } from '../../../core/services/notification';

@Component({
  selector: 'app-header',
  standalone: true,
  imports: [RouterLink, RouterLinkActive],
  templateUrl: './header.html',
  styleUrl: './header.css'
})
export class Header {
  readonly auth = inject(Auth);
  private readonly router = inject(Router);
  private readonly permission = inject(Permissions);
  readonly logoUrl = environment.assetsBaseUrl + 'images/logo.svg';
  readonly roleLabel = computed(() => this.permission.getRoleLabel());

  readonly mobileMenuOpen = signal(false);
  private readonly notificationService = inject(NotificationService);

  readonly pendingAccountDeletionCount = this.notificationService.pendingAccountDeletionCount;

  constructor() {
    effect(onCleanup => {
      this.notificationService.reset();

      if (this.auth.authenticated() && this.canManageUsers()) {
        const subscription = this.notificationService
          .refreshPendingAccountDeletionCount()
          .subscribe({
            error: () => this.notificationService.reset()
          });

        onCleanup(() => subscription.unsubscribe());
      }
    });
  }

  logout(): void {
      this.auth.logout().subscribe({
          next: () => {
              this.mobileMenuOpen.set(false);
              void this.router.navigateByUrl('/login');
          },
          error: () => {
              alert('La déconnexion a échoué. Veuillez réessayer.');
          }
      });
  }

  canManageUsers() : boolean {
    return this.permission.canManageUsers();
  }
}
