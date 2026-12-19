import {
    Component,
    computed,
    inject,
    input,
    output,
    signal,
    OnInit
} from '@angular/core';

import {
    FormBuilder,
    ReactiveFormsModule,
    Validators
} from '@angular/forms';

import { SessionsService } from '../../../../core/api/sessions';
import { SessionPlanningService } from '../../../../core/api/session-plannings';
import { Permissions } from '../../../../core/auth/permissions';
import { Visibility } from '../../../../core/models/visibility';

import { Session } from '../../../sessions/models/session';

import {
    SessionPlanning,
    SessionPlanningPayload
} from '../../models/session-planning';

@Component({
    selector: 'app-planning-manage',
    imports: [ReactiveFormsModule],
    templateUrl: './planning-manage.html',
    styleUrl: './planning-manage.css'
})
export class PlanningManage implements OnInit {

    private readonly fb = inject(FormBuilder);
    private readonly sessionsService = inject(SessionsService);
    private readonly planningService = inject(SessionPlanningService);
    private readonly permissions = inject(Permissions);
    readonly date = input.required<string>();
    readonly planning = input<SessionPlanning | null>(null);
    readonly sessionId = input<number | null>(null);
    readonly saved = output<SessionPlanning>();
    readonly cancelled = output<void>();
    readonly sessions = signal<Session[]>([]);
    readonly selectedSession = signal<Session | null>(null);
    readonly search = signal('');
    readonly loading = signal(true);
    readonly saving = signal(false);
    readonly loadError = signal<string | null>(null);
    readonly error = signal<string | null>(null);

    readonly isEditing = computed(() => {
        return this.planning() !== null;
    });

    readonly form = this.fb.group({

        session: this.fb.control<number | null>(
            null,
            Validators.required
        ),

        date: this.fb.nonNullable.control(
            '',
            Validators.required
        ),

        visibility: this.fb.nonNullable.control(
            Visibility.PRIVATE,
            Validators.required
        ),

        comment: this.fb.nonNullable.control('')
    });

    readonly filteredSessions = computed(() => {

        const search = this.search().trim().toLowerCase();

        return this.sessions().filter(session =>
            session.name.toLowerCase().includes(search)
        );
    });

    readonly availableVisibilities = computed(() => {

        const session = this.selectedSession();

        let visibilities: Visibility[] = [];

        if (session !== null) {

            visibilities = this.permissions
                .getAvailableVisibilities()
                .filter(visibility => {

                    if (visibility === Visibility.PRIVATE) {
                        return true;
                    }

                    if (visibility === Visibility.ORGANIZATION) {
                        return session.visibility !== Visibility.PRIVATE;
                    }

                    return session.visibility === Visibility.GLOBAL;
                });
        }

        return visibilities;
    });

    ngOnInit(): void {

        const planning = this.planning();

        this.form.patchValue({

            session: planning?.session.id
                ?? this.sessionId(),

            date: planning?.date.substring(0, 10)
                ?? this.date(),

            visibility: planning?.visibility
                ?? Visibility.PRIVATE,

            comment: planning?.comment ?? ''
        });

        this.loadSessions();
    }

    loadSessions(): void {

        this.loading.set(true);
        this.loadError.set(null);

        this.sessionsService.getAll().subscribe({

            next: sessions => {

                this.sessions.set(sessions);

                const sessionId =
                    this.form.controls.session.value;

                const selected = sessions.find(
                    session => session.id === sessionId
                );

                if (selected) {
                    this.selectSession(selected);
                } else {
                    this.form.controls.session.setValue(null);
                    this.selectedSession.set(null);
                }

                this.loading.set(false);
            },

            error: () => {

                this.loadError.set(
                    'Impossible de charger les séances.'
                );

                this.loading.set(false);
            }
        });
    }

    selectSession(session: Session): void {

        if (session.id === null) {
            return;
        }

        this.selectedSession.set(session);

        this.form.controls.session.setValue(session.id);

        const visibility =
            this.form.controls.visibility.value;

        if (!this.availableVisibilities().includes(visibility)) {

            this.form.controls.visibility.setValue(
                Visibility.PRIVATE
            );
        }
    }

    getVisibilityLabel(visibility: Visibility): string {

        const labels: Record<Visibility, string> = {

            [Visibility.PRIVATE]: 'Privée',

            [Visibility.ORGANIZATION]: 'Organisation',

            [Visibility.GLOBAL]: 'Globale'
        };

        return labels[visibility] ?? '';
    }

    onSubmit(): void {

        if (this.saving() || this.loading() || this.loadError()) {
            return;
        }

        if (this.form.invalid) {

            this.form.markAllAsTouched();

            return;
        }

        const values = this.form.getRawValue();

        if (values.session === null) {
            return;
        }

        if (!this.availableVisibilities().includes(values.visibility)) {

            this.error.set('Visibilité non autorisée.');

            return;
        }

        const payload: SessionPlanningPayload = {

            session: values.session,

            date: values.date,

            visibility: values.visibility,

            comment: values.comment.trim() || null
        };

        const planning = this.planning();

        this.saving.set(true);

        this.error.set(null);

        const request = planning === null
            ? this.planningService.create(payload)
            : this.planningService.update(planning.id, payload);

        request.subscribe({

            next: response => {

                this.saving.set(false);

                this.saved.emit(response);
            },

            error: () => {

                this.error.set(
                    'Impossible d’enregistrer la planification.'
                );

                this.saving.set(false);
            }
        });
    }

    cancel(): void {

        if (!this.saving()) {
            this.cancelled.emit();
        }
    }
}
