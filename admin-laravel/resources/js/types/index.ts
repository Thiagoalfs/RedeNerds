import { LucideIcon } from 'lucide-react';

export interface Auth {
    user: User;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
}

export interface AdminUser {
    id: number;
    usuario: string;
    nick: string;
    email: string | null;
    cargo: string | null;
    cargo_nivel: string | null;
    modulos: string[];
}

export interface NavModule {
    key: string;
    label: string;
    grupo: 'geral' | 'loja' | 'rede' | 'sistema';
    href: string;
    icon: string;
}

export interface FlashMessages {
    success?: string | null;
    error?: string | null;
}

export interface SharedData {
    name: string;
    quote?: { message: string; author: string };
    auth: Auth;
    [key: string]: unknown;
}

export interface AdminSharedProps {
    name: string;
    auth: {
        user: AdminUser | null;
    };
    flash: FlashMessages;
    navModules: NavModule[];
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
}
