interface Member {
    id: number;
    name: string;
    birth_year: number | null;
    photo: string | null;
    bio: string | null;
    updated_at: string;
}
interface Family {
    id: number;
    name: string;
    description: string | null;
    people: Member[];
    links: { id: number; source: number; target: number; kind: string }[];
}
interface Suggestion {
    source: { name: string; id: number | null };
    target: { name: string; id: number | null };
    kind: string;
    token: string;
}
