import { environment } from '../../../environments/environment';

export const Api = {
  AUTHENTICATION : environment.apiBaseUrl + '/login',
  LOGOUT : environment.apiBaseUrl + '/logout',
  REFRESH_TOKEN : environment.apiBaseUrl + '/refresh-token',
  STATS : environment.apiBaseUrl + '/stats',
  SESSIONS : environment.apiBaseUrl + '/sessions',
  SESSIONS_EXPORT : environment.apiBaseUrl + '/exports/sessions',
  ACTIVITIES : environment.apiBaseUrl + '/activities',
  BLOCKS : environment.apiBaseUrl + '/blocks',
  EXERCISES : environment.apiBaseUrl + '/exercices',
  USERS : environment.apiBaseUrl + '/users',
  PROFILE : environment.apiBaseUrl + '/users/me',
  REGISTER : environment.apiBaseUrl + '/register',
  ORGANIZATIONS : environment.apiBaseUrl + '/organizations',
  SESSION_PLANNINGS: environment.apiBaseUrl + '/session/plannings',
  NOTIFICATIONS: environment.apiBaseUrl + '/notifications',
} as const;
