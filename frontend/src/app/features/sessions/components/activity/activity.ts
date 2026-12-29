
import { Component, input, output, signal, OnInit, inject } from '@angular/core';
import {
  FormArray,
  FormBuilder,
  FormControl,
  FormGroup,
  ReactiveFormsModule
} from '@angular/forms';
import type { Exercise } from '../../models/session';
import { createExerciseForm } from '../../forms/session-form.factory';
import { VisibilitySelector } from '../../../../shared/components/visibility-selector/visibility-selector';
import { ExerciseService } from '../../../../core/api/exercises';
import { ExerciseSelectorComponent } from '../../../../components/exercise-selector/exercise-selector';
import { ExerciseCreateComponent } from '../../../../components/exercise-create/exercise-create';
import { DurationUnit } from '../../../../core/models/duration-unit';

type ExerciseForm = FormGroup<{
  id: FormControl<number | null>;
  name: FormControl<string>;
  description: FormControl<string>;
}>;

@Component({
  selector: 'tbody[app-activity]',
  exportAs: 'appActivity',
  host: { '[class.mobile-collapsed]': 'mobileCollapsed() && !(form().invalid && form().touched)' },
  standalone: true,
  imports: [ReactiveFormsModule, VisibilitySelector, ExerciseSelectorComponent, ExerciseCreateComponent],
  templateUrl: './activity.html',
  styleUrl: './activity.css'
})
export class ActivityComponent  implements OnInit {
  readonly form = input.required<FormGroup>();
  readonly durationUnit = input.required<DurationUnit>();
  readonly DurationUnit = DurationUnit;
  readonly remove = output<void>();
  readonly mobileIndex = input(0);
  readonly mobileCollapsed = signal(false);
  readonly showInstruction = signal(true);
  readonly exerciseCount = signal(0);
  readonly exerciseSelectorOpen = signal(false);
  readonly exerciseCreateOpen = signal(false);
  private readonly exerciseService = inject(ExerciseService);
  readonly availableExercises = this.exerciseService.exercises;
  constructor(private readonly fb: FormBuilder) {}

  get visibilityControl(): FormControl {
    return this.form().get('visibility') as FormControl;
  }

  get exercises(): FormArray<ExerciseForm> {
    return this.form().get('exercises') as FormArray<ExerciseForm>;
  }

  get hydration(): boolean {
    return this.form().get('hydration')?.value === true;
  }

  ngOnInit(): void {
    this.exerciseCount.set(this.exercises.length);
  }

  toggleHydration(checked: boolean): void {
    this.form().get('hydration')?.setValue(checked);
  }

  selectExistingExercise(exercise: Exercise): void {
    if (this.exercises.length >= 2) return;

    this.exercises.push(
      createExerciseForm(this.fb, exercise)
    );

    this.exerciseCount.set(this.exercises.length);
    this.exerciseSelectorOpen.set(false);
  }

  openExerciseCreate(): void {
      if (this.exercises.length >= 2) return;

      this.exerciseSelectorOpen.set(false);
      this.exerciseCreateOpen.set(true);
  }

  cancelExerciseCreate(): void {
      this.exerciseCreateOpen.set(false);
      this.openExerciseSelector();
  }

  onExerciseCreated(exercise: Exercise): void {
    this.exerciseCreateOpen.set(false);
    this.selectExistingExercise(exercise);
  }


  openExerciseSelector(): void {
    if (this.exercises.length >= 2) return;

    this.exerciseSelectorOpen.set(true);
  }


  removeExercise(index: number): void {
    // Une activité de travail doit conserver un exercice.
    this.exercises.removeAt(index);
    this.exerciseCount.set(this.exercises.length);
  }

  removeInstruction(): void {
    this.form().get('instruction')?.setValue('');
    this.showInstruction.set(false);
  }

  restoreInstruction(): void {
    this.showInstruction.set(true);
  }
}
