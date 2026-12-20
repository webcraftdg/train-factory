import {
    Component,
    computed,
    input,
    output,
    signal,
    effect
} from '@angular/core';

import { CalendarDay } from '../../models/calendar-day';

@Component({
    selector: 'app-calendar-month',
    imports: [],
    templateUrl: './calendar-month.html',
    styleUrl: './calendar-month.css'
})
export class CalendarMonth {

    readonly selectedDate = input.required<string>();
    readonly planningCounts = input.required<ReadonlyMap<string, number>>();

    readonly dateSelected = output<string>();

    private readonly today = new Date();

    readonly currentMonth = signal(
        new Date(
            this.today.getFullYear(),
            this.today.getMonth(),
            1
        )
    );

    readonly weekdays = [
        'Lun', 'Mar', 'Mer', 'Jeu',
        'Ven', 'Sam', 'Dim'
    ];

    readonly monthLabel = computed(() => {
        return this.currentMonth().toLocaleDateString(
            'fr-FR',
            {
                month: 'long',
                year: 'numeric'
            }
        );
    });

    readonly days = computed<CalendarDay[]>(() => {
        return this.generateDays(this.currentMonth());
    });

    constructor() {
        effect(() => {

            const [year, month] = this.selectedDate()
                .split('-')
                .map(Number);

            this.currentMonth.set(
                new Date(year, month - 1, 1)
            );
        });
    }
    previousMonth(): void {
        this.changeMonth(-1);
    }

    nextMonth(): void {
        this.changeMonth(1);
    }

    goToToday(): void {
        const today = new Date();

        this.currentMonth.set(
            new Date(
                today.getFullYear(),
                today.getMonth(),
                1
            )
        );

        this.dateSelected.emit(this.formatDate(today));
    }

    selectDay(day: CalendarDay): void {

        if (!day.currentMonth) {
            const [year, month] = day.date
                .split('-')
                .map(Number);

            this.currentMonth.set(
                new Date(year, month - 1, 1)
            );
        }

        this.dateSelected.emit(day.date);
    }

    getPlanningCount(date: string): number {
        return this.planningCounts().get(date) ?? 0;
    }

    private changeMonth(offset: number): void {
        const current = this.currentMonth();

        this.currentMonth.set(
            new Date(
                current.getFullYear(),
                current.getMonth() + offset,
                1
            )
        );
    }

    private generateDays(month: Date): CalendarDay[] {

        const year = month.getFullYear();
        const monthIndex = month.getMonth();

        const firstDay = new Date(year, monthIndex, 1);

        const offset = (firstDay.getDay() + 6) % 7;

        const today = this.formatDate(new Date());

        return Array.from({ length: 42 }, (_, index) => {

            const date = new Date(
                year,
                monthIndex,
                index - offset + 1
            );

            const formattedDate = this.formatDate(date);

            return {
                date: formattedDate,
                day: date.getDate(),
                currentMonth: date.getMonth() === monthIndex,
                today: formattedDate === today
            };
        });
    }

    private formatDate(date: Date): string {

        const year = date.getFullYear();

        const month = String(date.getMonth() + 1)
            .padStart(2, '0');

        const day = String(date.getDate())
            .padStart(2, '0');

        return year + '-' + month + '-' + day;
    }
}
