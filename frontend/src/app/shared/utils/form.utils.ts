export function focusFirstInvalidField(): void {
    requestAnimationFrame(() => {
        const firstInvalid = document.querySelector<HTMLElement>(
            'input.ng-invalid, textarea.ng-invalid, select.ng-invalid'
        );

        firstInvalid?.scrollIntoView({
            behavior: 'smooth',
            block: 'center'
        });

        firstInvalid?.focus({ preventScroll: true });
    });
}
