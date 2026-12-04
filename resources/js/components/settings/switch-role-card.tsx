import { router } from '@inertiajs/react';

import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type RoleOption = {
    id: number;
    name: string;
};

type SwitchRoleCardProps = {
    roles?: RoleOption[];
    activeRole?: string;
};

const ROLE_LABELS: Record<string, string> = {
    Administrator: 'Login as Admin',
    'MCIIS Staff': 'Login as MCIIS Staff',
    Faculty: 'Login as Faculty',
    Student: 'Login as Student',
};

export default function SwitchRoleCard({ roles = [], activeRole }: SwitchRoleCardProps) {
    const availableRoles = [...roles]
        .filter((role) => Boolean(role?.name))
        .sort((left, right) => left.name.localeCompare(right.name));

    if (availableRoles.length <= 1) {
        return null;
    }

    return (
        <Card className="border border-border bg-card shadow-none dark:bg-neutral-700">
            <CardHeader className="flex-row items-start justify-between gap-4 space-y-0 pb-3">
                <div className="space-y-1">
                    <CardTitle className="text-base">Switch Role</CardTitle>
                    <CardDescription>Choose the role you want to use for this session.</CardDescription>
                </div>
             <span
                role="status"
                aria-label={`Current role: ${activeRole ?? 'Unknown'}`}
                className="inline-flex shrink-0 items-center gap-1.5 rounded-xl bg-muted px-2.5 py-0.5 text-xs font-normal leading-5 text-foreground"
            >
                <span className="size-1.5 rounded-full bg-emerald-500" aria-hidden="true" />
                {activeRole ?? 'Unknown'}
            </span>
            </CardHeader>

            <CardContent>
                <div className="flex flex-wrap gap-3">
                    {availableRoles.map((role) => {
                        const normalizedName = role.name.trim();
                        const isActive = normalizedName.toLowerCase() === (activeRole ?? '').toLowerCase();
                        const label = ROLE_LABELS[normalizedName] ?? `Login as ${normalizedName}`;

                        return (
                           <Button
                                key={role.id}
                                type="button"
                                variant={isActive ? 'default' : 'outline'}
                                size="sm"
                                className={
                                    isActive
                                        ? 'border-[#003566] bg-[#003566] text-white hover:bg-[#002a52] disabled:opacity-100 dark:border-[#00509d] dark:bg-[#00509d] dark:text-white dark:hover:bg-[#00447f]'
                                        : undefined
                                }
                                onClick={() => router.post('/settings/profile/switch-role', { role: normalizedName }, { preserveScroll: true })}
                                disabled={isActive}
                            >
                                {label}
                            </Button>
                        );
                    })}
                </div>
            </CardContent>
        </Card>
    );
}