export interface Registration {
    email: string;
    firstname: string;
    lastname: string;
    plainOrganization: string;
    plainPassword: PlainPassword;
}

export interface PlainPassword {
    first: string;
    second: string;
}
