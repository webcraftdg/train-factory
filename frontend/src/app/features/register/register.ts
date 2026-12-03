import { Component, signal } from '@angular/core';

@Component({
  imports: [],
  selector: 'app-register',
  styleUrl: './register.css',
  templateUrl: './register.html',
})
export class Register {
  readonly loading = signal(false);
  readonly error = signal<string | null>(null);
  readonly success = signal(false);

}
