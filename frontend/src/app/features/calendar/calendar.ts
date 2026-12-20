import {
    Component,
    computed,
    inject,
    signal
} from '@angular/core';

import { CalendarMonth } from './components/calendar-month/calendar-month';
import { SessionPlanningService } from '../../core/api/session-plannings';
import { SessionPlanning } from './models/session-planning';
import { PlanningList } from './components/planning-list/planning-list';
import { ActivatedRoute, Router } from '@angular/router';
import { PlanningManage } from './components/planning-manage/planning-manage';
import { Permissions } from '../../core/auth/permissions';

@Component({
    selector: 'app-calendar',
    imports: [
      CalendarMonth,
      PlanningList,
      PlanningManage
    ],
    templateUrl: './calendar.html',
    styleUrl: './calendar.css'
})
export class Calendar {

    private readonly planningService = inject(SessionPlanningService);
    private readonly route = inject(ActivatedRoute);
    private readonly router = inject(Router);
    readonly plannings = signal<SessionPlanning[]>([]);
    readonly loading = signal(false);
    readonly error = signal<string | null>(null);
    private readonly permissions = inject(Permissions);
    readonly managingPlanning = signal(false);
    readonly editingPlanning = signal<SessionPlanning | null>(null);
    readonly preselectedSessionId = signal<number | null>(null);
    readonly deletingId = signal<number | null>(null);
    readonly deleteError = signal<string | null>(null);


    readonly canCreatePlanning = computed(() => {
        return this.permissions.canCreatePlanning();
    });

    readonly selectedDate = signal(
      this.getInitialDate()
    );

    readonly selectedDateLabel = computed(() => {

        const [year, month, day] = this.selectedDate()
            .split('-')
            .map(Number);

        return new Date(
            year,
            month - 1,
            day
        ).toLocaleDateString('fr-FR', {
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year: 'numeric'
        });
    });

    readonly planningsByDate = computed(() => {

        const result = new Map<string, SessionPlanning[]>();
        for (const planning of this.plannings()) {

            const date = planning.date.substring(0, 10);
            const items = result.get(date) ?? [];
            items.push(planning);
            result.set(date, items);
        }

        return result;
    });

    readonly selectedPlannings = computed(() => {

        return this.planningsByDate()
            .get(this.selectedDate()) ?? [];
    });

    readonly planningCounts = computed(() => {

        const result = new Map<string, number>();
        this.planningsByDate().forEach((items, date) => {
            result.set(date, items.length);
        });

        return result;
    });

    constructor() {

      this.initializePlanningAction();
      this.loadPlannings();
    }

    loadPlannings(): void {

        this.loading.set(true);
        this.error.set(null);

        this.planningService.getAll().subscribe({

            next: (plannings) => {
                this.plannings.set(plannings);
                this.loading.set(false);
            },
            error: () => {
                this.error.set(
                    'Impossible de charger les planifications.'
                );

                this.loading.set(false);
            }
        });
    }

    private initializePlanningAction(): void {

        const params = this.route.snapshot.queryParamMap;
        const action = params.get('action');
        const sessionId = Number(params.get('sessionId'));

        if (action === 'planifier') {
            if (
                this.canCreatePlanning() &&
                Number.isSafeInteger(sessionId) &&
                sessionId > 0
            ) {

                this.editingPlanning.set(null);
                this.preselectedSessionId.set(sessionId);
                this.managingPlanning.set(true);
            }

            void this.router.navigate([], {

                relativeTo: this.route,

                queryParams: {
                    action: null,
                    sessionId: null,
                    date: this.selectedDate()
                },

                queryParamsHandling: 'merge',
                replaceUrl: true
            });
        }
    }
    selectDate(date: string): void {

        if (this.managingPlanning()) {
            this.closePlanningManage();
        }

        this.deleteError.set(null);
        this.selectedDate.set(date);
        void this.router.navigate([], {

            relativeTo: this.route,
            queryParams: {
                date: date
            },
            queryParamsHandling: 'merge',
            replaceUrl: true
        });
    }

    private getInitialDate(): string {
        const date = this.route.snapshot.queryParamMap.get('date');

        let result = this.getToday();

        if (date && /^\d{4}-\d{2}-\d{2}$/.test(date)) {
            const [year, month, day] = date
                .split('-')
                .map(Number);
            const parsedDate = new Date(year, month - 1, day);
            if (
                parsedDate.getFullYear() === year &&
                parsedDate.getMonth() === month - 1 &&
                parsedDate.getDate() === day
            ) {
                result = date;
            }
        }

        return result;
    }
    editPlanning(planning: SessionPlanning): void {

        if (
            this.permissions.canEditPlanning() &&
            planning.canEdit
        ) {

            this.editingPlanning.set(planning);

            this.preselectedSessionId.set(null);

            this.managingPlanning.set(true);
        }
    }
    deletePlanning(planning: SessionPlanning): void {
      if (
          !this.permissions.canDeletePlanning() ||
          !planning.canEdit ||
          this.deletingId() !== null
      ) {
          return;
      }

      const confirmed = confirm(
          'Supprimer la planification de la séance « '
          + planning.session.name
          + ' » du '
          + planning.date.substring(0, 10)
          + ' ?\n\nLa séance elle-même sera conservée.'
      );

      if (!confirmed) {
          return;
      }

      this.deletingId.set(planning.id);
      this.deleteError.set(null);
      this.planningService.delete(planning.id).subscribe({
            next: () => {

                this.plannings.update(items =>
                    items.filter(item => item.id !== planning.id)
                );
                this.deletingId.set(null);
            },

            error: () => {

                this.deleteError.set(
                    'Impossible de supprimer cette planification.'
                );
                this.deletingId.set(null);
            }
        });
    }

    private getToday(): string {

        const today = new Date();
        const year = today.getFullYear();
        const month = String(today.getMonth() + 1)
            .padStart(2, '0');
        const day = String(today.getDate())
            .padStart(2, '0');

        return year + '-' + month + '-' + day;
    }

    createPlanning(): void {
        if (this.canCreatePlanning()) {
            this.editingPlanning.set(null);
            this.preselectedSessionId.set(null);
            this.managingPlanning.set(true);
        }
    }

    closePlanningManage(): void {
        this.managingPlanning.set(false);
        this.editingPlanning.set(null);
        this.preselectedSessionId.set(null);
    }

    onPlanningSaved(planning: SessionPlanning): void {
        this.closePlanningManage();
        this.selectDate(planning.date.substring(0, 10));
        this.loadPlannings();
    }
}
