import { Component, inject, OnInit, signal } from '@angular/core';
import { FormBuilder, FormGroup, ReactiveFormsModule } from '@angular/forms';
import { ActivatedRoute } from '@angular/router';
import { UserService } from '../../../core/services/user';
import { User } from '../../../core/models/user';
import { UserFormData } from '../../../core/models/user-form';
import { createUserForm } from '../../../shared/forms/user-form.factory';
import { UserFormMode } from '../../../core/models/user-form-mode';
import { focusFirstInvalidField } from '../../../shared/utils/form.utils';
import { HttpErrorResponse } from '@angular/common/http';

@Component({
  imports: [ReactiveFormsModule],
  selector: 'app-user-edit',
  styleUrl: './user-edit.css',
  templateUrl: './user-edit.html',
})
export class UserEdit implements OnInit
{
  private readonly fb = inject(FormBuilder);
  private readonly route = inject(ActivatedRoute);
  private readonly userService = inject(UserService);
  public form: FormGroup | null = null;
  readonly user = signal<User | null>(null);
  readonly loading = signal(false);
  readonly saving = signal(false);
  readonly error = signal<string | null>(null);
  readonly success = signal(false);
  readonly userId = signal<number>(-1);


  ngOnInit(): void {
    const id = Number(this.route.snapshot.paramMap.get('id'));
    this.userId.set(id);
    this.loadUser(id);
  }


  onSubmit(): void {
    if (this.form) {
      if (this.form.invalid) {
        this.form.markAllAsTouched();
        focusFirstInvalidField();
        return;
      }
      const userData = this.form.value as Partial<UserFormData>;
      this.saving.set(true);
      this.error.set(null);
      const request = this.userService.update(this.userId(), userData);
      request.subscribe({
        next: (response) => {
          this.saving.set(false);
          this.success.set(true);
           this.form?.get('plainPassword')?.reset();
          console.log('Utilisateur enregistrée :', response);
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

  loadUser(id:number): void {
    this.loading.set(true);
    this.error.set(null);

    this.userService.getOne(id).subscribe({
      next: data => {
        this.user.set(data);
        const userData = this.loadData(this.user());
        this.form = createUserForm(this.fb, UserFormMode.EDIT, userData, false);
        this.loading.set(false);
      },
      error: () => {
        this.error.set('Impossible de charger un utilisateur.');
        this.loading.set(false);
      }
    });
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
}
