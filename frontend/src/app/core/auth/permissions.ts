import { Injectable, inject, computed } from '@angular/core';
import { Auth } from './auth';
import { Visibility } from '../models/visibility';

export enum Role {
    SUPER_ADMIN = 'ROLE_SUPER_ADMIN',
    ADMIN = 'ROLE_ADMIN',
    CREATOR = 'ROLE_CREATOR',
    COACH = 'ROLE_COACH',
    TRAINEE = 'ROLE_TRAINEE'
}

@Injectable({
    providedIn: 'root'
})
export class Permissions {

    private readonly auth = inject(Auth);

    private readonly hierarchy: Record<Role, Role[]> = {
        [Role.SUPER_ADMIN]: [
            Role.ADMIN,
            Role.CREATOR,
            Role.COACH,
            Role.TRAINEE
        ],
        [Role.ADMIN]: [
            Role.CREATOR,
            Role.COACH,
            Role.TRAINEE
        ],
        [Role.CREATOR]: [
            Role.COACH,
            Role.TRAINEE
        ],
        [Role.COACH]: [
            Role.TRAINEE
        ],
        [Role.TRAINEE]: []
    };

    readonly roles = computed(() => {
        const roles = new Set<string>();

        for (const role of this.auth.roles()) {
            roles.add(role);

            for (const inherited of this.hierarchy[role as Role] ?? []) {
                roles.add(inherited);
            }
        }

        return roles;
    });

    hasRole(role: Role): boolean {
        return this.roles().has(role);
    }

    canListSessions(): boolean {
        return this.hasRole(Role.TRAINEE);
    }

    canViewSession(): boolean {
        return this.hasRole(Role.TRAINEE);
    }

    canCreateSession(): boolean {
        return this.hasRole(Role.CREATOR);
    }

    canEditSession(): boolean {
        return this.hasRole(Role.CREATOR);
    }

    canDuplicateSession(visibility: Visibility): boolean {

        return this.isSuperAdmin() ||
            (
                this.hasRole(Role.CREATOR) &&
                visibility !== Visibility.GLOBAL
            );
    }

    canDeleteSession(): boolean {
        return this.hasRole(Role.CREATOR);
    }

    canExportSession(): boolean {
        return this.hasRole(Role.COACH);
    }
    canManageUsers() : boolean {
      return this.hasRole(Role.ADMIN);
    }
    isSuperAdmin(): boolean {
      return this.hasRole(Role.SUPER_ADMIN);
    }
    isAdmin(): boolean {
      return this.hasRole(Role.ADMIN);
    }
    getAvailableVisibilities() : Visibility[]
    {
      const visibilities: Visibility[] = [
          Visibility.PRIVATE,
          Visibility.ORGANIZATION
      ];
      if (this.isSuperAdmin() === true) {
        visibilities.push(Visibility.GLOBAL);
      }
      return visibilities;
    }
    canViewCalendar(): boolean {

        return this.hasRole(Role.TRAINEE)
            || this.isSuperAdmin();
    }

    canCreatePlanning(): boolean {

        return this.hasRole(Role.CREATOR)
            || this.isSuperAdmin();
    }

    canEditPlanning(): boolean {

        return this.hasRole(Role.CREATOR)
            || this.isSuperAdmin();
    }

    canDeletePlanning(): boolean {

        return this.hasRole(Role.CREATOR)
            || this.isSuperAdmin();
    }

    getRoleLabel(): string {
        let label = '';

        if (this.isSuperAdmin()) {
            label = 'Système';
        } else if (this.hasRole(Role.ADMIN)) {
            label = 'Administrateur';
        } else if (this.hasRole(Role.CREATOR)) {
            label = 'Créateur';
        } else if (this.hasRole(Role.COACH)) {
            label = 'Moniteur';
        } else if (this.hasRole(Role.TRAINEE)) {
            label = 'Pratiquant';
        }

        return label;
    }
}
