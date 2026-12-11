import { HttpClient } from '@angular/common/http';
import { inject, Service } from '@angular/core';
import { Observable } from 'rxjs';
import { Api } from '../api/api';
import { Organization } from '../models/organization';

@Service()
export class OrganizationService {
  private readonly http = inject(HttpClient);

  search(name:string): Observable<Organization[]> {
    return this.http.get<Organization[]>(Api.ORGANIZATIONS, {
      params: { name: name }
    });
  }
}
