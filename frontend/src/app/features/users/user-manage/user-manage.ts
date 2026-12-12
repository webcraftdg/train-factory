import { Component, DestroyRef, inject, OnInit, signal } from '@angular/core';
import { FormBuilder, FormControl, FormGroup, ReactiveFormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { UserService } from '../../../core/services/user';
import { User } from '../../../core/models/user';
import { UserFormData } from '../../../core/models/user-form';
import { createUserForm } from '../../../shared/forms/user-form.factory';
import { UserFormMode } from '../../../core/models/user-form-mode';
import { focusFirstInvalidField } from '../../../shared/utils/form.utils';
import { HttpErrorResponse } from '@angular/common/http';
import { Permissions, Role } from '../../../core/auth/permissions';
import { OrganizationService } from '../../../core/services/organization';
import { Organization } from '../../../core/models/organization';
import {
    debounceTime,
    distinctUntilChanged,
    switchMap,
    catchError,
    of
} from 'rxjs';

import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { PasswordInputComponent } from '../../../shared/components/password-input/password-input';

@Component({
  imports: [ReactiveFormsModule, RouterLink, PasswordInputComponent],
  selector: 'app-user-nanage',
  styleUrl: './user-manage.css',
  templateUrl: './user-manage.html',
})
export class UserManage implements OnInit
{
  private readonly fb = inject(FormBuilder);
  private readonly route = inject(ActivatedRoute);
  private readonly userService = inject(UserService);
  private readonly router = inject(Router);
  readonly permissions = inject(Permissions);
  private mode:UserFormMode = UserFormMode.CREATE;
  public form: FormGroup | null = null;
  readonly UserFormMode = UserFormMode;
  readonly Role = Role;
  readonly user = signal<User | null>(null);
  readonly loading = signal(false);
  readonly saving = signal(false);
  readonly error = signal<string | null>(null);
  readonly success = signal(false);
  readonly userId = signal<number>(-1);
  private readonly organizationService = inject(OrganizationService);
  private readonly destroyRef = inject(DestroyRef);
  public returnUrl = '/mon-profil';

readonly organizations = signal<Organization[]>([]);
readonly organizationLoading = signal(false);
readonly selectedOrganization = signal<Organization | null>(null);

readonly organizationSearch = new FormControl('', {
    nonNullable: true
});



  ngOnInit(): void {
    const id = this.route.snapshot.paramMap.get('id');
    if (id === null) {
      this.mode = UserFormMode.CREATE;
    } else {
        this.mode = UserFormMode.EDIT;
        this.userId.set(Number(id));
    }
    this.loadUser();
  }


  onSubmit(): void {
    if (this.form) {
      if (this.form.invalid) {
        this.form.markAllAsTouched();
        focusFirstInvalidField();
        return;
      }
      const userData = this.form.value;
      this.saving.set(true);
      this.error.set(null);
      const request = (this.mode === UserFormMode.CREATE) ?
      this.userService.create(userData as UserFormData) :
      this.userService.update(this.userId(), userData as Partial<UserFormData>);
      request.subscribe({
        next: (response) => {
          this.saving.set(false);
          this.success.set(true);
          this.manageRedirection();
          this.router.navigateByUrl(this.returnUrl);
        },

        error: (error: HttpErrorResponse) => {
          this.saving.set(false);
          this.success.set(false);
          console.error('Erreur serveur :', error);
          this.error.set(
            error.error?.message ?? "Impossible d'enregistrer l'utilisateur."
          );
        }
      });
    }
  }

  loadUser(): void {
    this.loading.set(true);
    this.error.set(null);
    if (this.mode === UserFormMode.EDIT) {
      this.userService.getOne(this.userId()).subscribe({
        next: data => {
          this.user.set(data);
          const userData = this.loadData(this.user());
          this.form = createUserForm(
            this.fb,
            this.mode,
            userData,
            this.permissions.isAdmin(),
            this.permissions.isSuperAdmin()
          );
          if (userData.organization?.id) {
            this.selectedOrganization.set(userData.organization);
          }
          this.loading.set(false);
          this.mode = UserFormMode.EDIT;
        },
        error: () => {
          this.error.set('Impossible de charger un utilisateur.');
          this.loading.set(false);
        }
      });
    } else {
      this.form = createUserForm(
          this.fb,
          this.mode,
          undefined,
          this.permissions.isAdmin(),
          this.permissions.isSuperAdmin()
      );
      this.loading.set(false);
    }
    if (this.permissions.isSuperAdmin()) {
        this.initOrganizationSearch();
    }
  }

  loadData(user:User | null) : UserFormData
  {
      const userFormData = {} as UserFormData;
      userFormData.active = user?.active ?? false;
      userFormData.lastname = user?.lastname ?? '';
      userFormData.firstname = user?.firstname ?? '';
      userFormData.email = user?.email ?? '';
      userFormData.role = user?.roles[0];
      userFormData.organization = user?.organization;
      return userFormData;
  }

  selectOrganization(organization: Organization): void {
      this.selectedOrganization.set(organization);

      this.form?.patchValue({
          organization: organization.id,
          plainOrganization: ''
      });

      this.organizations.set([]);
  }

  selectNewOrganization(): void {
      this.selectedOrganization.set(null);

      this.form?.patchValue({
          organization: null,
          plainOrganization: this.organizationSearch.value.trim()
      });

      this.organizations.set([]);
  }

  get passwordControl(): FormControl {
    return this.form?.get('plainPassword.first') as FormControl;
  }

  get passwordConfirmationControl(): FormControl {
    return this.form?.get('plainPassword.second') as FormControl;
  }

  private initOrganizationSearch(): void {
      this.organizationSearch.valueChanges.pipe(
          debounceTime(300),
          distinctUntilChanged(),
          switchMap(name => {
              if (name.trim().length < 2) {
                  this.organizationLoading.set(false);
                  return of([]);
              }

              this.organizationLoading.set(true);

              return this.organizationService.search(name.trim()).pipe(
                  catchError(() => of([]))
              );
          }),
          takeUntilDestroyed(this.destroyRef)
      ).subscribe(organizations => {
          this.organizations.set(organizations);
          this.organizationLoading.set(false);
      });
  }

  private manageRedirection() : void {
    const from = this.route.snapshot.queryParamMap.get('from');
    this.returnUrl = from === 'utilisateurs'
        || this.mode === UserFormMode.CREATE
            ? '/utilisateurs'
            : '/mon-profil';
    }
}
