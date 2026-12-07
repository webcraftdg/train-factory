import { Role } from '../auth/permissions';
import { Organization } from './organization';
import { PlainPassword } from './registration';

export interface UserFormData {
    firstname: string;
    lastname: string;
    email: string;
    plainOrganization?: string;
    plainPassword?: PlainPassword;
    role?: Role;
    active?: boolean;
    organization?: Organization | null;
}
