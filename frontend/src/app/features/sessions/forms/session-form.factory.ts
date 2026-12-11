
import {
  FormArray,
  FormBuilder,
  FormGroup,
  Validators,
  AbstractControl,
  ValidationErrors
} from '@angular/forms';

import {
  Block,
  Activity,
  Exercise,
  Session
} from '../models/session';
import { Visibility } from '../../../core/models/visibility';

const durationPattern = /^(?:\d+|\[\d+\+\d+\]|\d+\[\d+\+\d+\])$/;

function atLeastOneActivity(
  control: AbstractControl
): ValidationErrors | null {
  return (control as FormArray).length > 0
    ? null
    : { required: true };
}

export function createExerciseForm(
  fb: FormBuilder,
  exercise?: Exercise
): FormGroup {
  const disabled = exercise?.canEdit === false;
  return fb.group({
    id: fb.control<number | null>(exercise?.id ?? null),

    name: fb.nonNullable.control(
      {
        value: exercise?.name ?? '',
        disabled : disabled
      },
      [
      Validators.required,
      Validators.pattern(/\S/)
    ]),
    visibility: fb.nonNullable.control(
            {value : exercise?.visibility ?? Visibility.PRIVATE,
              disabled: disabled
            },
            [Validators.required]
        ),
    description: fb.nonNullable.control(
      {
        value: exercise?.description ?? '',
        disabled : disabled
      }, [
      Validators.required,
      Validators.pattern(/\S/)
    ]),
    canEdit: fb.nonNullable.control(exercise?.canEdit ?? true),
  });
}

export function createActivityForm(
  fb: FormBuilder,
  activity?: Activity
): FormGroup {
  return fb.group({
    id: fb.control<number | null>(activity?.id ?? null),

    name: fb.nonNullable.control(activity?.name ?? ''),

    description: fb.nonNullable.control(activity?.description ?? ''),

    objective: fb.nonNullable.control(activity?.objective ?? '', [
      Validators.required,
      Validators.pattern(/\S/)
    ]),

    instruction: fb.nonNullable.control(activity?.instruction ?? '', [
      Validators.required,
      Validators.pattern(/\S/)
    ]),
    visibility: fb.nonNullable.control(
            activity?.visibility ?? Visibility.PRIVATE,
            [Validators.required]
        ),
    duration: fb.nonNullable.control(activity?.duration ?? '', [
      Validators.required,
      Validators.pattern(durationPattern)
    ]),
    hydration: fb.nonNullable.control(activity?.hydration ?? false),
    separatorAfter: [activity?.separatorAfter ?? false],
    exercises: fb.array<FormGroup>(
      (activity?.exercises ?? []).map(exercise =>
        createExerciseForm(fb, exercise)
      )
    ),
    canEdit: fb.nonNullable.control(activity?.canEdit ?? true),
  });
}

export function createBlockForm(
  fb: FormBuilder,
  block?: Block
): FormGroup {
  return fb.group({
    id: fb.control<number | null>(block?.id ?? null),

    name: fb.nonNullable.control(block?.name ?? ''),

    description: fb.nonNullable.control(block?.description ?? '', [
      Validators.required,
      Validators.pattern(/\S/)
    ]),

    objective: fb.nonNullable.control(block?.objective ?? ''),

    instruction: fb.nonNullable.control(block?.instruction ?? ''),
    visibility: fb.nonNullable.control(
            block?.visibility ?? Visibility.PRIVATE,
            [Validators.required]
        ),
    activities: fb.array<FormGroup>(
      (block?.activities ?? []).map(activity =>
        createActivityForm(fb, activity)
      ),
      [atLeastOneActivity]
    ),
    canEdit: fb.nonNullable.control(block?.canEdit ?? true),

  });
}


export function createSessionForm(
    fb: FormBuilder,
    session?: Session
) {
    return fb.group({
        id: fb.control<number | null>(session?.id ?? null),

        name: fb.nonNullable.control(session?.name ?? '', [
            Validators.required,
            Validators.pattern(/\S/)
        ]),

        description: fb.nonNullable.control(session?.description ?? '', [
            Validators.required,
            Validators.pattern(/\S/)
        ]),

        target: fb.nonNullable.control(session?.target ?? '', [
            Validators.required,
            Validators.pattern(/\S/)
        ]),

        visibility: fb.nonNullable.control(
            session?.visibility ?? Visibility.PRIVATE,
            [Validators.required]
        ),

        blocks: fb.array<FormGroup>(
            (session?.blocks ?? []).map(block =>
                createBlockForm(fb, block)
            )
        ),
        canEdit: fb.nonNullable.control(session?.canEdit ?? true),
    });
}
