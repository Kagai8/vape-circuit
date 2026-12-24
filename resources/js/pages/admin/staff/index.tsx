import { ExportMenu } from '@/components/admin/export-menu';
import { Alert } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Pagination, perPageParam } from '@/components/ui/pagination';
import AdminLayout from '@/layouts/admin-layout';
import type { Paginated } from '@/types/catalogue';
import { Link, router } from '@inertiajs/react';
import { Pencil, Plus, Search, ShieldCheck, UserCog } from 'lucide-react';
import { useState, type FormEvent } from 'react';

interface StaffRow {
    id: number;
    name: string;
    email: string;
    role: 'admin' | 'staff';
    role_label: string;
    is_self: boolean;
    email_verified: boolean;
    created_at_label: string | null;
    edit_url: string;
}

interface StaffIndexProps {
    staff: Paginated<StaffRow>;
    filters: {
        q: string;
        role: string;
    };
    roles: Array<{ value: string; label: string; description: string }>;
    stats: {
        admins: number;
        staff: number;
    };
}

const selectClass =
    'h-11 w-full rounded-xl border border-line bg-surface px-3.5 text-sm text-ink transition-colors focus-visible:border-electric-500 focus-visible:ring-4 focus-visible:ring-electric-500/12 focus-visible:outline-none';

function initialsOf(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');
}

export default function StaffIndex({
    staff,
    filters,
    roles,
    stats,
}: StaffIndexProps) {
    const [query, setQuery] = useState(filters.q);
    const [role, setRole] = useState(filters.role);
    const perPage = perPageParam(staff.per_page);

    const applyFilters = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            '/admin/staff',
            {
                ...(query.trim() !== '' ? { q: query.trim() } : {}),
                ...(role !== '' ? { role } : {}),
                ...(perPage !== null ? { per_page: perPage } : {}),
            },
            { preserveState: true, replace: true },
        );
    };

    const resetFilters = () => {
        setQuery('');
        setRole('');
        router.get(
            '/admin/staff',
            perPage !== null ? { per_page: perPage } : {},
            { replace: true },
        );
    };

    const hasFilters = query.trim() !== '' || role !== '';

    const hrefForPage = (page: number) => {
        const params = new URLSearchParams();

        if (filters.q !== '') {
            params.set('q', filters.q);
        }

        if (filters.role !== '') {
            params.set('role', filters.role);
        }

        params.set('page', String(page));

        return `/admin/staff?${params.toString()}`;
    };

    return (
        <AdminLayout
            title="Staff & access"
            description="Create accounts for the team and choose whether each person is an administrator or staff."
            active="staff"
        >
            <div className="grid grid-cols-1 gap-5">
                <div className="flex justify-end">
                    <ExportMenu table="staff" />
                </div>
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <Card className="p-4">
                        <p className="font-mono text-[10px] font-semibold tracking-[0.14em] text-muted uppercase">
                            Team accounts
                        </p>
                        <p className="mt-1 font-display text-2xl font-bold text-ink">
                            {stats.admins + stats.staff}
                        </p>
                    </Card>
                    <Card className="p-4">
                        <p className="font-mono text-[10px] font-semibold tracking-[0.14em] text-muted uppercase">
                            Administrators
                        </p>
                        <p className="mt-1 font-display text-2xl font-bold text-ink">
                            {stats.admins}
                        </p>
                    </Card>
                    <Card className="p-4">
                        <p className="font-mono text-[10px] font-semibold tracking-[0.14em] text-muted uppercase">
                            Staff
                        </p>
                        <p className="mt-1 font-display text-2xl font-bold text-ink">
                            {stats.staff}
                        </p>
                    </Card>
                </div>

                <Card className="p-4">
                    <form
                        onSubmit={applyFilters}
                        className="grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,1fr)_11rem_auto] sm:items-end"
                    >
                        <div className="grid grid-cols-1 gap-1.5">
                            <Label htmlFor="staff-search">Search</Label>
                            <Input
                                id="staff-search"
                                type="search"
                                value={query}
                                onChange={(event) =>
                                    setQuery(event.target.value)
                                }
                                placeholder="Search by name or email"
                            />
                        </div>
                        <div className="grid grid-cols-1 gap-1.5">
                            <Label htmlFor="staff-role-filter">Role</Label>
                            <select
                                id="staff-role-filter"
                                value={role}
                                onChange={(event) =>
                                    setRole(event.target.value)
                                }
                                className={selectClass}
                            >
                                <option value="">All roles</option>
                                {roles.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <Button type="submit" size="sm">
                                <Search aria-hidden="true" />
                                Filter
                            </Button>
                            {hasFilters && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    onClick={resetFilters}
                                >
                                    Reset
                                </Button>
                            )}
                            <Button
                                asChild
                                size="sm"
                                variant="secondary"
                                className="sm:ml-auto"
                            >
                                <Link href="/admin/staff/create">
                                    <Plus aria-hidden="true" />
                                    New team member
                                </Link>
                            </Button>
                        </div>
                    </form>
                </Card>

                {staff.data.length === 0 ? (
                    <EmptyState
                        icon={UserCog}
                        title={
                            hasFilters
                                ? 'No team members match those filters'
                                : 'No team accounts yet'
                        }
                        description={
                            hasFilters
                                ? 'Try a different name, email or role.'
                                : 'Create an administrator or staff account to let someone help run the store.'
                        }
                        action={
                            hasFilters ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={resetFilters}
                                >
                                    Clear filters
                                </Button>
                            ) : (
                                <Button asChild>
                                    <Link href="/admin/staff/create">
                                        <Plus aria-hidden="true" />
                                        New team member
                                    </Link>
                                </Button>
                            )
                        }
                    />
                ) : (
                    <Card className="overflow-hidden">
                        <ul className="divide-y divide-line">
                            {staff.data.map((member) => (
                                <li
                                    key={member.id}
                                    className="flex flex-wrap items-center gap-3 px-4 py-4 sm:flex-nowrap sm:gap-4 sm:px-5"
                                >
                                    <span
                                        aria-hidden="true"
                                        className="flex size-10 shrink-0 items-center justify-center rounded-full bg-navy-900 text-xs font-bold text-white"
                                    >
                                        {initialsOf(member.name)}
                                    </span>
                                    <div className="min-w-0 flex-1 basis-48">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <p className="text-sm font-semibold text-ink">
                                                {member.name}
                                            </p>
                                            {member.is_self && (
                                                <Badge variant="soft">
                                                    You
                                                </Badge>
                                            )}
                                            {!member.email_verified && (
                                                <Badge variant="warning">
                                                    Unverified
                                                </Badge>
                                            )}
                                        </div>
                                        <p className="mt-0.5 truncate text-[13px] text-muted">
                                            {member.email}
                                        </p>
                                        <p className="mt-1 font-mono text-[11px] text-muted">
                                            Added{' '}
                                            {member.created_at_label ?? '—'}
                                        </p>
                                    </div>
                                    <Badge
                                        variant={
                                            member.role === 'admin'
                                                ? 'brand'
                                                : 'outline'
                                        }
                                        className="shrink-0"
                                    >
                                        {member.role === 'admin' && (
                                            <ShieldCheck
                                                aria-hidden="true"
                                                className="size-3"
                                            />
                                        )}
                                        {member.role_label}
                                    </Badge>
                                    <Button
                                        asChild
                                        variant="secondary"
                                        size="sm"
                                    >
                                        <Link href={member.edit_url}>
                                            <Pencil aria-hidden="true" />
                                            Edit
                                        </Link>
                                    </Button>
                                </li>
                            ))}
                        </ul>
                        <div className="border-t border-line px-4 py-3 sm:px-5">
                            <p className="text-xs text-muted">
                                Showing {staff.from}–{staff.to} of {staff.total}{' '}
                                team{' '}
                                {staff.total === 1 ? 'account' : 'accounts'}.
                            </p>
                        </div>
                    </Card>
                )}

                <Pagination
                    currentPage={staff.current_page}
                    lastPage={staff.last_page}
                    perPage={staff.per_page}
                    total={staff.total}
                    hrefForPage={hrefForPage}
                />

                <Alert variant="info" title="How permissions work">
                    Administrators can manage store settings, import catalogues
                    and manage team accounts. Staff can handle products, stock,
                    orders and customer enquiries, but cannot change settings or
                    team access.
                </Alert>
            </div>
        </AdminLayout>
    );
}
