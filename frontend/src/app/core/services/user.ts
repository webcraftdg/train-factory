import { HttpClient } from '@angular/common/http';
import { Service, inject } from '@angular/core';
import {User} from '../models/user';
import { Registration } from '../models/registration';
import { Observable } from 'rxjs';
import { Api } from '../api/api';
@Service()
export class UserService {
  private readonly http = inject(HttpClient);

  register(registration: Registration): Observable<User> {
    return this.http.post<User>(Api.REGISTER, registration);
  }

  update(id: number, user: User): Observable<User> {
    return this.http.patch<User>(
      `${Api.USERS}/${id}`,
      user
    );
  }

  create(user: User): Observable<User> {
    return this.http.patch<User>(Api.USERS,user);
  }

  getProfil(): Observable<User> {
    return this.http.get<User>(`${Api.USERS}/me`);
  }

}
