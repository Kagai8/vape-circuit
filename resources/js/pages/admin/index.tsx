import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import AdminLayout from '@/layouts/admin-layout';
import type { SharedPageProps } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import {
    ArrowUpRight,
    Check,
    Fingerprint,
    MessageSquareText,
    Package,
    PenLine,
    ReceiptText,
    Settings,
    ShieldCheck,
    UserCog,
    Users,
} from 'lucide-react';

interface AdminIndexProps {
    access: {
        roles: string[];
        permissions: string[];
    };
}

const modules: Array<{
    title: string;
    copy: string;
    icon: typeof Package;
    href?: string;
    permission?: string;
}> = [
    {
        title: 'Catalogue & stock',
        copy: 'Categories, products up to 200 per category, variants, stock adjustments and CSV import with a template.',
        icon: Package,
        href: '/admin/products',
        permission: 'products.view',
    },
    {
        title: 'Orders & delivery',
        copy: 'Searchable orders, fulfilment updates, restock-aware cancellations, refunds and delivery details.',
        icon: ReceiptText,
        href: '/admin/orders',
        permission: 'orders.view',
    },
    {
        title: 'Customers',
        copy: 'Customer accounts, contact details and order history in one view.',
        icon: Users,
        permission: 'customers.view',
    },
    {
        title: 'Content & SEO',
        copy: 'Dynamic CMS sections, pages, navigation, announcements and page-level SEO settings.',
        icon: PenLine,
    },
    {
        title: 'Enquiries',
        copy: 'Contact form messages and customer enquiries, with replies from the dashboard.',
        icon: MessageSquareText,
    },
    {
        title: 'Staff & access',
        copy: 'Create admin and staff accounts, assign roles and control who can access each workspace module.',
        icon: UserCog,
        href: '/admin/staff',
        permission: 'staff.manage',
    },
    {
        title: 'Store settings',
        copy: 'Contact details, delivery rates, payment provider credentials and pickup information.',
        icon: Settings,
        href: '/admin/settings',
        permission: 'settings.manage',
    },
];

const foundationPoints = [
    'Email and password sign-in with verified accounts',
    'Passkey sign-in and passkey management',
    'Password reset and password confirmation',
    'Admin and staff roles with granular permissions',
];

function roleLabel(roles: string[]): string {
    if (roles.includes('admin')) {
        return 'Administrator';
    }

    if (roles.includes('staff')) {
        return 'Staff';
    }

    return 'Customer';
}

export default function AdminIndex({ access }: AdminIndexProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const user = auth?.user ?? null;
    const role = roleLabel(access.roles);

    return (
        <AdminLayout
            title="Overview"
            description="Your back-office foundation is live. The catalogue, orders, CMS and settings modules plug in here next."
            active="overview"
        >
            <div className="grid gap-5">
                <div className="grid gap-4 lg:grid-cols-[1.15fr_0.85fr]">
                    <Card className="relative overflow-hidden border-navy-950 bg-navy-950 text-white">
                        <div
                            aria-hidden="true"
                            className="bg-editorial-grid-dark pointer-events-none absolute inset-0 opacity-55"
                        />
                        <div
                            aria-hidden="true"
                            className="pointer-events-none absolute -top-20 -right-16 size-64 rounded-full bg-electric-500/25 blur-3xl"
                        />
                        <div className="relative flex flex-col gap-5 p-5 sm:p-6">
                            <div className="flex items-start justify-between gap-3">
                                <div>
                                    <p className="font-mono text-[10.5px] font-semibold tracking-[0.18em] text-electric-300 uppercase">
                                        Admin workspace
                                    </p>
                                    <h2 className="mt-2.5 font-display text-2xl leading-tight font-bold tracking-[-0.03em] text-white sm:text-3xl">
                                        Welcome, {user?.name ?? 'there'}.
                                    </h2>
                                    <p className="mt-2.5 max-w-lg text-sm leading-relaxed text-white/65">
                                        You’re signed in with the{' '}
                                        <span className="font-semibold text-white">
                                            {role}
                                        </span>{' '}
                                        role. Authentication, passkeys and
                                        permissions are wired up and protecting
                                        this workspace.
                                    </p>
                                </div>
                                <span className="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-white/10 text-electric-300 ring-1 ring-white/10">
                                    <ShieldCheck
                                        aria-hidden="true"
                                        className="size-5"
                                    />
                                </span>
                            </div>

                            <ul className="grid gap-2 sm:grid-cols-2">
                                {foundationPoints.map((point) => (
                                    <li
                                        key={point}
                                        className="flex items-start gap-2 text-[13px] leading-relaxed text-white/80"
                                    >
                                        <span className="mt-0.5 flex size-4.5 shrink-0 items-center justify-center rounded-full bg-electric-500/20 text-electric-300 ring-1 ring-electric-400/30">
                                            <Check
                                                aria-hidden="true"
                                                className="size-2.5"
                                                strokeWidth={3}
                                            />
                                        </span>
                                        {point}
                                    </li>
                                ))}
                            </ul>

                            <div className="flex flex-wrap gap-2.5">
                                <Button asChild size="sm">
                                    <Link href="/">
                                        View storefront
                                        <ArrowUpRight aria-hidden="true" />
                                    </Link>
                                </Button>
                                <Button
                                    asChild
                                    size="sm"
                                    variant="outline"
                                    className="border-white/20 bg-transparent text-white hover:border-white/40 hover:bg-white/10 hover:text-white focus-visible:ring-offset-navy-950"
                                >
                                    <Link href="/account">Your account</Link>
                                </Button>
                            </div>
                        </div>
                    </Card>

                    <Card>
                        <CardHeader>
                            <div className="flex items-center justify-between gap-3">
                                <CardTitle>Your access</CardTitle>
                                <Badge variant="brand">
                                    <Fingerprint
                                        aria-hidden="true"
                                        className="size-3"
                                    />
                                    {role}
                                </Badge>
                            </div>
                            <CardDescription>
                                Roles and permissions come from the database and
                                are enforced on every admin route.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-4">
                            <div>
                                <p className="font-mono text-[10px] font-semibold tracking-[0.16em] text-muted uppercase">
                                    Roles
                                </p>
                                <div className="mt-2 flex flex-wrap gap-1.5">
                                    {access.roles.map((roleName) => (
                                        <Badge
                                            key={roleName}
                                            variant="navy"
                                            className="capitalize"
                                        >
                                            {roleName}
                                        </Badge>
                                    ))}
                                </div>
                            </div>
                            <div>
                                <p className="font-mono text-[10px] font-semibold tracking-[0.16em] text-muted uppercase">
                                    Permissions ({access.permissions.length})
                                </p>
                                <div className="mt-2 flex flex-wrap gap-1.5">
                                    {access.permissions.map((permission) => (
                                        <span
                                            key={permission}
                                            className="rounded-full border border-line bg-surface-subtle px-2.5 py-1 font-mono text-[11px] text-ink-soft"
                                        >
                                            {permission}
                                        </span>
                                    ))}
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <section>
                    <div className="mb-3 flex items-end justify-between gap-3">
                        <div>
                            <h2 className="font-display text-xl font-bold tracking-[-0.025em] text-ink">
                                Workspace modules
                            </h2>
                            <p className="mt-1 text-sm text-muted">
                                Live modules and the areas still to come, built
                                in phases.
                            </p>
                        </div>
                        <Badge variant="soft" className="hidden sm:inline-flex">
                            Phase 5 accounts & orders live
                        </Badge>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        {modules
                            .filter(
                                (module) =>
                                    !module.permission ||
                                    access.permissions.includes(
                                        module.permission,
                                    ),
                            )
                            .map((module) => {
                            const content = (
                                <Card
                                    className={
                                        module.href
                                            ? 'h-full transition group-hover:border-electric-300 group-hover:shadow-[0_16px_40px_-24px_rgba(11,102,255,0.45)]'
                                            : 'h-full'
                                    }
                                >
                                    <CardHeader>
                                        <div className="flex items-center justify-between gap-3">
                                            <span className="flex size-10 items-center justify-center rounded-xl bg-electric-50 text-electric-600 ring-1 ring-electric-100">
                                                <module.icon
                                                    aria-hidden="true"
                                                    className="size-5"
                                                />
                                            </span>
                                            {module.href ? (
                                                <Badge variant="success">
                                                    Live
                                                    <ArrowUpRight
                                                        aria-hidden="true"
                                                        className="size-3"
                                                    />
                                                </Badge>
                                            ) : (
                                                <Badge variant="soft">
                                                    Soon
                                                </Badge>
                                            )}
                                        </div>
                                        <CardTitle className="mt-2">
                                            {module.title}
                                        </CardTitle>
                                        <CardDescription>
                                            {module.copy}
                                        </CardDescription>
                                    </CardHeader>
                                </Card>
                            );

                            return module.href ? (
                                <Link
                                    key={module.title}
                                    href={module.href}
                                    className="group block h-full rounded-2xl focus-visible:ring-2 focus-visible:ring-electric-500 focus-visible:ring-offset-2 focus-visible:outline-none"
                                >
                                    {content}
                                </Link>
                            ) : (
                                <div key={module.title} className="h-full">
                                    {content}
                                </div>
                            );
                        })}
                    </div>
                </section>
            </div>
        </AdminLayout>
    );
}
