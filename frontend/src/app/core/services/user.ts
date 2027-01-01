import { HttpClient } from '@angular/common/http';
import { Service, inject } from '@angular/core';
import {User, AccountDeletionRequest} from '../models/user';
import { Registration } from '../models/registration';
import { Observable } from 'rxjs';
import { Api } from '../api/api';
import { UserFormData } from '../models/user-form';
@Service()
export class UserService {
  private readonly http = inject(HttpClient);

  register(registration: Registration): Observable<User> {
    return this.http.post<User>(Api.REGISTER, registration);
  }

  update(id: number, user: Partial<UserFormData>): Observable<User> {
    return this.http.patch<User>(
      `${Api.USERS}/${id}`,
      user
    );
  }

  create(user: UserFormData): Observable<User> {
    return this.http.post<User>(Api.USERS,user);
  }

  getProfil(): Observable<User> {
    return this.http.get<User>(Api.PROFILE);
  }

  getOne(id: number): Observable<User> {
    return this.http.get<User>(`${Api.USERS}/${id}`);
  }

  getAll(): Observable<User[]> {
    return this.http.get<User[]>(Api.USERS);
  }

  requestDeletion( id: number, data: AccountDeletionRequest): Observable<unknown> {
    return this.http.post<unknown>(
      Api.USERS + '/' + id + '/request-deletion',
      data
    );
  }
  cancelDeletion(
    userId: number,
    notificationId: number,
    data: AccountDeletionRequest
  ): Observable<void> {
    return this.http.post<void>(
      `${Api.USERS}/${userId}/request-deletion/${notificationId}/cancel`,
      data
    );
  }

  delete(id: number): Observable<void> {
    return this.http.delete<void>(Api.USERS + '/' + id);
  }

}
