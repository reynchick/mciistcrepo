import { type ReactNode } from 'react';

type Props = {
    children: ReactNode;
    headerAction?: ReactNode;
};

export default function SettingsLayout({ children, headerAction }: Props) {
    return (
        <div className="space-y-6 px-4 py-6 sm:px-6">
            <header className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div className="space-y-0.5">
                    <h2 className="text-xl font-semibold tracking-tight">Settings</h2>
                    <p className="text-sm text-muted-foreground">Manage your profile and account settings</p>
                </div>
                {headerAction}
            </header>
            <section className="space-y-4">{children}</section>
        </div>
    );
}
