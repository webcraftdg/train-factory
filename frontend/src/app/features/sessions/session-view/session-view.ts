import { Component, computed, inject, OnInit, signal } from '@angular/core';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { SessionsService } from '../../../core/api/sessions';
import { Permissions } from '../../../core/auth/permissions';
import { Session } from '../models/session';

@Component({
    selector: 'app-session-view',
    standalone: true,
    imports: [RouterLink],
    templateUrl: './session-view.html',
    styleUrl: './session-view.css'
})
export class SessionView implements OnInit {

    private readonly route = inject(ActivatedRoute);
    private readonly sessionsService = inject(SessionsService);
    readonly fromCalendar = this.route.snapshot.queryParamMap.get('from') === 'calendrier';
    readonly calendarDate = this.route.snapshot.queryParamMap.get('date');

    readonly permissions = inject(Permissions);
    readonly session = signal<Session | null>(null);
    readonly loading = signal(true);
    readonly error = signal<string | null>(null);

    readonly completedActivities = signal<Set<string>>(new Set());

    readonly totalActivities = computed(() => {
        return this.session()?.blocks.reduce(
            (total, block) => total + block.activities.length,
            0
        ) ?? 0;
    });

    readonly completedCount = computed(() => {
        return this.completedActivities().size;
    });

    readonly progress = computed(() => {
        const total = this.totalActivities();

        return total === 0
            ? 0
            : Math.round(this.completedCount() / total * 100);
    });

    ngOnInit(): void {
        const id = Number(this.route.snapshot.paramMap.get('id'));

        if (!Number.isSafeInteger(id) || id <= 0) {
            this.error.set('Identifiant de séance invalide.');
            this.loading.set(false);
            return;
        }

        this.sessionsService.getOne(id).subscribe({
            next: session => {
                this.session.set(session);
                this.loading.set(false);
            },
            error: () => {
                this.error.set('Impossible de charger cette séance.');
                this.loading.set(false);
            }
        });
    }

    isActivityCompleted(
        blockIndex: number,
        activityIndex: number
    ): boolean {
        const key = blockIndex + '-' + activityIndex;

        return this.completedActivities().has(key);
    }

    toggleActivity(
        blockIndex: number,
        activityIndex: number
    ): void {
        const key = blockIndex + '-' + activityIndex;

        this.completedActivities.update(current => {
            const completed = new Set(current);

            if (completed.has(key)) {
                completed.delete(key);
            } else {
                completed.add(key);
            }

            return completed;
        });
    }

    resetProgress(): void {
        this.completedActivities.set(new Set());
    }
}
