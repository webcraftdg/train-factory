import { inject, Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { Api } from './api';

import {
    SessionPlanning,
    SessionPlanningPayload
} from '../../features/calendar/models/session-planning';

@Injectable({
    providedIn: 'root'
})
export class SessionPlanningService {

    private readonly http = inject(HttpClient);

    getAll(): Observable<SessionPlanning[]> {
        return this.http.get<SessionPlanning[]>(
            Api.SESSION_PLANNINGS
        );
    }

    getOne(id: number): Observable<SessionPlanning> {
        return this.http.get<SessionPlanning>(
            Api.SESSION_PLANNINGS + '/' + id
        );
    }

    create(
        planning: SessionPlanningPayload
    ): Observable<SessionPlanning> {
        return this.http.post<SessionPlanning>(
            Api.SESSION_PLANNINGS,
            planning
        );
    }

    update(
        id: number,
        planning: Partial<SessionPlanningPayload>
    ): Observable<SessionPlanning> {
        return this.http.patch<SessionPlanning>(
            Api.SESSION_PLANNINGS + '/' + id,
            planning
        );
    }

    delete(id: number): Observable<void> {
        return this.http.delete<void>(
            Api.SESSION_PLANNINGS + '/' + id
        );
    }
}
