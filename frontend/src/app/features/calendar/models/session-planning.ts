import { Session } from '../../sessions/models/session';
import { Visibility } from '../../../core/models/visibility';

export interface SessionPlanning {
    id: number;
    session: Session;
    visibility: Visibility;
    date: string;
    comment: string | null;
    dateCreate: string;
    dateUpdate: string;
    canEdit: boolean;
}

export interface SessionPlanningPayload {
    session: number;
    visibility: Visibility;
    date: string;
    comment: string | null;
}
