import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { AuthUser } from '@/types';
import { Link, router } from '@inertiajs/react';
import {
    LayoutDashboard,
    LogOut,
    MapPin,
    Package,
    ShieldCheck,
    UserRound,
} from 'lucide-react';

function initialsOf(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');
}

export function AccountMenu({ user }: { user: AuthUser | null }) {
    if (!user) {
        return null;
    }

    const isStaff = user.roles.some((role) =>
        ['admin', 'staff'].includes(role),
    );

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <button
                    type="button"
                    className="vc-account-btn vc-account-btn--named focus-visible:outline-offset-4"
                    aria-label={`Account menu for ${user.name}`}
                >
                    <span className="vc-account-avatar" aria-hidden="true">
                        {initialsOf(user.name)}
                    </span>
                    <span className="vc-account-name">
                        {user.name.split(/\s+/)[0] || 'Profile'}
                    </span>
                </button>
            </DropdownMenuTrigger>

            <DropdownMenuContent className="w-64" align="end">
                <DropdownMenuLabel className="py-2">
                    <span className="block truncate text-sm font-semibold text-ink">
                        {user.name}
                    </span>
                    <span className="mt-0.5 block truncate text-xs font-normal text-muted">
                        {user.email}
                    </span>
                </DropdownMenuLabel>
                <DropdownMenuSeparator />
                <DropdownMenuItem asChild>
                    <Link href="/account">
                        <UserRound aria-hidden="true" />
                        Profile
                    </Link>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <Link href="/account/orders">
                        <Package aria-hidden="true" />
                        My orders
                    </Link>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <Link href="/track">
                        <MapPin aria-hidden="true" />
                        Track an order
                    </Link>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <Link href="/account/addresses">
                        <LayoutDashboard aria-hidden="true" />
                        Saved addresses
                    </Link>
                </DropdownMenuItem>
                {isStaff && (
                    <DropdownMenuItem asChild>
                        <Link href="/admin">
                            <ShieldCheck aria-hidden="true" />
                            Admin dashboard
                        </Link>
                    </DropdownMenuItem>
                )}
                <DropdownMenuSeparator />
                <DropdownMenuItem
                    onSelect={() => router.post('/logout')}
                    className="text-danger-600 focus:bg-danger-50 focus:text-danger-700 data-[highlighted]:bg-danger-50 data-[highlighted]:text-danger-700 [&_svg]:text-danger-500"
                >
                    <LogOut aria-hidden="true" />
                    Sign out
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
