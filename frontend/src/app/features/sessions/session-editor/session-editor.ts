
import { ChangeDetectorRef, Component, inject, signal} from '@angular/core';
import { Router, ActivatedRoute } from '@angular/router';
import {
  FormArray,
  FormBuilder,
  FormGroup,
  ReactiveFormsModule,
  FormControl
} from '@angular/forms';

import {
  createBlock,
  Session
} from '../models/session';

import { BlockComponent } from '../components/block/block';
import { SessionsService } from '../../../core/api/sessions';
import { HttpErrorResponse } from '@angular/common/http';
import { createBlockForm,  createSessionForm } from '../forms/session-form.factory';
import { ExerciseService } from '../../../core/api/exercises';
import { Permissions } from '../../../core/auth/permissions';
import { Visibility } from '../../../core/models/visibility';
import { VisibilitySelector } from '../../../shared/components/visibility-selector/visibility-selector';
import { DurationUnit } from '../../../core/models/duration-unit';

@Component({
  selector: 'app-session-editor',
  standalone: true,
  imports: [ReactiveFormsModule, BlockComponent, VisibilitySelector],
  templateUrl: './session-editor.html',
  styleUrl: './session-editor.css'
})
export class SessionEditor {
  private readonly fb = inject(FormBuilder);
  public form: FormGroup = createSessionForm(this.fb);
  private readonly router = inject(Router);
  private readonly permissions = inject(Permissions);
  private readonly cdr = inject(ChangeDetectorRef);
  readonly Visibility = Visibility;
  readonly DurationUnit = DurationUnit;
  readonly availableVisibilities = this.permissions.getAvailableVisibilities();

  readonly saving = signal(false);
  readonly error = signal<string | null>(null);
  private readonly route = inject(ActivatedRoute);
  private readonly sessionService = inject(SessionsService);
  private readonly exerciseService = inject(ExerciseService);

  constructor() {
    this.exerciseService.load().subscribe({
        error: error => console.error(error)
    });
    const sessionId = this.route.snapshot.paramMap.get('id');

    if (sessionId === null) {
      this.initializeDefaultBlocks();
      return;
    }

    this.sessionService.getOne(Number(sessionId)).subscribe({
      next: (session) => {
        this.loadSession(session);
        console.log('Séance reçue depuis Symfony :', session);
      },
      error: (error: HttpErrorResponse) => {
        console.error('Erreur GET :', error);
        this.error.set(
          error.error?.message ?? 'Impossible de charger la séance.'
        );
      }
    });
  }

  get visibilityControl(): FormControl {
    return this.form.get('visibility') as FormControl;
  }
  get blocks(): FormArray<FormGroup> {
    return this.form.get('blocks') as FormArray<FormGroup>;
  }
  get options(): FormGroup {
    return this.form.get('options') as FormGroup;
  }

  get durationUnit(): DurationUnit {
    return this.options.get('durationUnit')?.value as DurationUnit;
  }

  addBlock(name = ''): FormGroup {
    const block = createBlock();
    block.name = name || block.name;

    const blockForm = createBlockForm(this.fb, block);
    this.blocks.push(blockForm);
    return blockForm;
  }

  private loadSession(session: Session): void {
    this.form = createSessionForm(this.fb, session);
    this.cdr.markForCheck();
  }

  removeBlock(index: number): void {
    this.blocks.removeAt(index);
  }

  onSubmit(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();

      requestAnimationFrame(() => {
        const firstInvalid = document.querySelector<HTMLElement>(
          'input.ng-invalid, textarea.ng-invalid, select.ng-invalid, input[aria-invalid="true"]'
        );

        firstInvalid?.scrollIntoView({
          behavior: 'smooth',
          block: 'center'
        });

        firstInvalid?.focus({ preventScroll: true });
      });
      return;
    }

    const session = this.form.getRawValue() as Session;
    this.saving.set(true);
    this.error.set(null);
    const request = session.id === null ? this.sessionService.create(session) : this.sessionService.update(session.id, session);

    request.subscribe({
      next: (response) => {
        this.saving.set(false);
        console.log('Séance enregistrée :', response);
        this.router.navigate(['/seances']);
      },

      error: (error: HttpErrorResponse) => {
        this.saving.set(false);
        console.error('Erreur serveur :', error);
        this.error.set(
          error.error?.message ?? "Impossible d'enregistrer la séance."
        );
      }
    });
    console.log('Session JSON', session);
  }

  private initializeDefaultBlocks(): void {
      const defaultBlocks = [
        'Échauffement',
        'Corps de séance',
        'Retour au calme'
      ];

      for (const name of defaultBlocks) {
        this.addBlock(name);
      }
  }

}
