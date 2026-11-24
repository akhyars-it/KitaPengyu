const AVATAR_TONES = [
    'bg-emerald-50 text-emerald-700',
    'bg-sky-50 text-sky-700',
    'bg-amber-50 text-amber-700',
    'bg-stone-100 text-stone-600',
    'bg-cyan-50 text-cyan-700',
] as const;

export function avatarTone(seed: string): string {
    let hash = 0;

    for (let index = 0; index < seed.length; index += 1) {
        hash = (hash + seed.charCodeAt(index) * (index + 1)) % AVATAR_TONES.length;
    }

    return AVATAR_TONES[hash] ?? AVATAR_TONES[0];
}

export function initials(name: string): string {
    const parts = name.trim().split(/\s+/).filter(Boolean);

    if (parts.length === 0) {
        return '?';
    }

    if (parts.length === 1) {
        return parts[0].charAt(0).toUpperCase();
    }

    return `${parts[0].charAt(0)}${parts[parts.length - 1].charAt(0)}`.toUpperCase();
}
