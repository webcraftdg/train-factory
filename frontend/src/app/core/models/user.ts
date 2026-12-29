import { Organization } from './organization';
import { Role } from '../auth/permissions';

export interface User {
    id: number;
    email: string;
    firstname: string;
    lastname: string;
    roles: Role[];
    active: boolean;
    organization: Organization | null;
    canDelete?: boolean;
    accountDeletionRequest?: {
      notificationId: number;
      dateEligible: string;
    } | null;
}

export interface AccountDeletionRequest {
  confirmed: boolean;
  deleteOrganization: boolean;
  deleteOrganizationUsers: boolean;
}

