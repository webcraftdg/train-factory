
import { Component, input, output, signal, inject} from '@angular/core';
import {
  FormArray,
  FormBuilder,
  FormGroup,
  ReactiveFormsModule,
  FormControl
} from '@angular/forms';

import { ActivityComponent } from '../activity/activity';
import { createActivity } from '../../models/session';
import { VisibilitySelector } from '../../../../shared/components/visibility-selector/visibility-selector';
import { DurationUnit } from '../../../../core/models/duration-unit';

import {
  createActivityForm
} from '../../forms/session-form.factory';
@Component({
  selector: 'app-block',
  standalone: true,
  imports: [ReactiveFormsModule, ActivityComponent, VisibilitySelector],
  templateUrl: './block.html',
  styleUrl: './block.css'
})
export class BlockComponent {
  readonly form = input.required<FormGroup>();
  readonly index = input.required<number>();
  readonly durationUnit = input.required<DurationUnit>();
  readonly remove = output<void>();

  constructor(private readonly fb: FormBuilder) {}

  readonly collapsed = signal(false);

  get activities(): FormArray<FormGroup> {
    return this.form().get('activities') as FormArray<FormGroup>;
  }
  get visibilityControl(): FormControl {
    return this.form().get('visibility') as FormControl;
  }
  addActivity(): void {
    const activity = createActivity();

    const blockName = this.form().get('name')?.value || 'Bloc';
    const activityNumber = this.activities.length + 1;

    activity.name = `${blockName} - Activité ${activityNumber}`;

    // Création de l'activité avec ses validateurs
    const activityForm = createActivityForm(this.fb, activity);

    this.activities.push(activityForm);
  }

  removeActivity(index: number): void {
    this.activities.removeAt(index);
  }
}
