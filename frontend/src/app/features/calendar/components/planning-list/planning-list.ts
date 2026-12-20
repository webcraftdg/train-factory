import {
    Component,
    input,
    output,
    inject
} from '@angular/core';
import { RouterLink } from '@angular/router';
import { SessionPlanning } from '../../models/session-planning';
import { Visibility } from '../../../../core/models/visibility';
import { Permissions } from '../../../../core/auth/permissions';
@Component({
    selector: 'app-planning-list',
    imports: [RouterLink],
    templateUrl: './planning-list.html',
    styleUrl: './planning-list.css'
})
export class PlanningList {

    readonly plannings = input.required<SessionPlanning[]>();

    readonly dateLabel = input.required<string>();
    readonly selectedDate = input.required<string>();
    readonly editRequested = output<SessionPlanning>();
    readonly deleteRequested = output<SessionPlanning>();
    readonly deletingId = input<number | null>(null);
    readonly permissions = inject(Permissions);

    getVisibilityLabel(visibility: Visibility): string {

        const labels: Record<Visibility, string> = {
            [Visibility.PRIVATE]: 'Privée',
            [Visibility.ORGANIZATION]: 'Organisation',
            [Visibility.GLOBAL]: 'Globale'
        };

        return labels[visibility] ?? '';
    }
}
