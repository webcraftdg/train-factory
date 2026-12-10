import { Component, inject, input } from '@angular/core';
import { FormControl, ReactiveFormsModule } from '@angular/forms';
import { Permissions } from '../../../core/auth/permissions';
import { Visibility } from '../../../core/models/visibility';

@Component({
    selector: 'app-visibility-selector',
    imports: [ReactiveFormsModule],
    templateUrl: './visibility-selector.html',
    styleUrl: './visibility-selector.css'
})
export class VisibilitySelector {

    private readonly permissions = inject(Permissions);
    readonly showLabel = input<boolean>(true);
    readonly Visibility = Visibility;

    readonly availableVisibilities =
        this.permissions.getAvailableVisibilities();

    readonly control = input.required<FormControl>();

    readonly label = input<string>('Visibilité');
}
