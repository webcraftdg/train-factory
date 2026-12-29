import { HttpClient } from '@angular/common/http';
import { Injectable, inject, signal } from '@angular/core';
import { Observable, tap } from 'rxjs';
import { Api } from '../api/api';

@Injectable({
  providedIn: 'root'
})
export class NotificationService {
  private readonly http = inject(HttpClient);

  private readonly count = signal(0);

  readonly pendingAccountDeletionCount = this.count.asReadonly();

  refreshPendingAccountDeletionCount(): Observable<{ count: number }> {
    return this.http.get<{ count: number }>(
      Api.NOTIFICATIONS + '/account-deletion-requests/count'
    ).pipe(
      tap(response => this.count.set(response.count))
    );
  }

  reset(): void {
    this.count.set(0);
  }
}
