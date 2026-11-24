export interface User {
    id: number;
    name: string;
    email: string;
    email_verified_at?: string | null;
    profile_picture_url?: string | null;
}

export interface SharedHouse {
    id: number;
    name: string;
    role: 'admin' | 'housemate';
    is_admin: boolean;
    house_code: string | null;
    payment_instructions: string | null;
    payment_qr_url: string | null;
    description: string | null;
}

export interface UnreadNotification {
    id: string;
    message: string;
    expense_name: string | null;
    amount_sen: number | null;
    actor_name: string | null;
    created_at: string | null;
}

export type PageProps<
    T extends Record<string, unknown> = Record<string, unknown>,
> = T & {
    auth: {
        user: User | null;
    };
    house: SharedHouse | null;
    flash: {
        status: string | null;
    };
    unread_notifications: UnreadNotification[];
    unread_notifications_count: number;
};
