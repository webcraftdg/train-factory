export function removeCanEdit<T>(data: T): T {
    return JSON.parse(
        JSON.stringify(data, (key, value) => {
            return key === 'canEdit' ? undefined : value;
        })
    ) as T;
}
