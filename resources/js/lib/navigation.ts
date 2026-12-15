import {
    BarChart3,
    FileText,
    FolderOpen,
    LayoutGrid,
    Mail,
    Settings,
    Users,
} from '@lucide/vue';
import { dashboard } from '@/routes';
import { index as analytics } from '@/routes/analytics';
import { index as contacts } from '@/routes/contacts';
import { index as documents } from '@/routes/documents';
import { index as emails } from '@/routes/emails';
import { index as templates } from '@/routes/templates';
import type { NavItem } from '@/types';

export const mainNavItems: NavItem[] = [
    { title: 'Dashboard', href: dashboard(), icon: LayoutGrid },
    { title: 'Emails', href: emails(), icon: Mail },
    { title: 'Templates', href: templates(), icon: FileText },
    { title: 'Documents', href: documents(), icon: FolderOpen },
    { title: 'Contacts', href: contacts(), icon: Users },
    { title: 'Analytics', href: analytics(), icon: BarChart3 },
    // Points at the /settings redirect so every settings sub-page highlights it.
    { title: 'Settings', href: '/settings', icon: Settings },
];
