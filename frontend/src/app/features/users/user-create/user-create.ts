import { Component, inject, signal } from '@angular/core';
import { FormBuilder } from '@angular/forms';
import { UserService } from '../../../core/services/user';
import { Router } from '@angular/router';
import { createUserForm } from '../../../shared/forms/user-form.factory';
import { UserFormMode } from '../../../core/models/user-form-mode';

@Component({
  imports: [],
  selector: 'app-user-create',
  styleUrl: './user-create.css',
  templateUrl: './user-create.html',
})
export class UserCreate {
  private readonly fb = inject(FormBuilder);
  private readonly userService = inject(UserService);
  private readonly router = inject(Router);
  readonly saving = signal(false);
  readonly error = signal<string | null>(null);
  readonly success = signal(false);
  readonly form = createUserForm(
      this.fb,
      UserFormMode.CREATE
  );
}
