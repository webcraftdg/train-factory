import { Registration } from "../../../core/models/registration";

export function createRegistration(): Registration {
  return {
    email: '',
    firstname: '',
    lastname: '',
    plainOrganization: '',
    plainPassword:  {
      first:'',
      second: ''
    },
  };
}
