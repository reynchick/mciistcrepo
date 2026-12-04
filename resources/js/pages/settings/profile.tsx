import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import { type Faculty, type SharedData } from '@/types';
import { Transition } from '@headlessui/react';
import { Form, Head, usePage } from '@inertiajs/react';
import { Textarea } from '@/components/ui/textarea';

import DeleteUser from '@/components/delete-user';
import InputError from '@/components/input-error';
import SwitchRoleCard from '@/components/settings/switch-role-card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Badge } from '@/components/ui/badge';
import { Progress } from '@/components/ui/progress';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppearanceTabs from '@/components/appearance-tabs';
import AppLayout from '@/layouts/app/app-layout';
import SettingsLayout from '@/layouts/settings/layout';

const settingsFieldClassName = 'dark:border-0 dark:bg-[#595959] dark:focus-visible:border-0 dark:disabled:opacity-100';

export default function Profile() {
    const { auth, faculty } = usePage<SharedData & { faculty?: Faculty | null }>().props;
    const isFacultyUser = (auth.user.roles ?? []).some((role) => (role.name ?? '').trim().toLowerCase() === 'faculty');

    const completionFields = [
        Boolean(auth.user.first_name?.trim()),
        Boolean(auth.user.last_name?.trim()),
        Boolean(auth.user.contact_number?.trim()),
        Boolean(faculty?.position?.trim()),
        Boolean(faculty?.designation?.trim()),
        Boolean(faculty?.orcid?.trim()),
        Boolean(faculty?.educational_attainment?.trim()),
        Boolean(faculty?.field_of_specialization?.trim()),
        Boolean(faculty?.research_interest?.trim()),
    ];
    const profileCompletion = isFacultyUser
        ? Math.round((completionFields.filter(Boolean).length / completionFields.length) * 100)
        : 100;

    return (
        <AppLayout>
            <Head title="Profile settings" />

            <SettingsLayout headerAction={<AppearanceTabs className="max-w-full overflow-x-auto" />}>
                <div className="space-y-4">
                    <SwitchRoleCard roles={auth.user.roles ?? []} activeRole={auth.activeRole ?? auth.user.role} />

                    {isFacultyUser && (
                        <Card className="border border-border bg-card shadow-none dark:bg-neutral-700">
                            <CardHeader className="flex-row items-start justify-between gap-4 space-y-0 pb-3">
                                <div className="space-y-1">
                                    <CardTitle className="text-base">Profile completion</CardTitle>
                                    <CardDescription>Complete your faculty profile to unlock all features.</CardDescription>
                                </div>
                                <Badge variant="secondary">{profileCompletion}%</Badge>
                            </CardHeader>
                            <CardContent>
                                <Progress value={profileCompletion} />
                            </CardContent>
                        </Card>
                    )}

                    <Form
                        {...ProfileController.update()}
                        options={{
                            preserveScroll: true,
                        }}
                        className="space-y-6"
                    >
                        {({ processing, recentlySuccessful, errors }) => (
                            <>
                                <div className="grid gap-4 xl:grid-cols-2">
                                    <Card className="border border-border bg-card shadow-none dark:bg-neutral-700">
                                        <CardHeader>
                                            <CardTitle>Profile information</CardTitle>
                                            <CardDescription>Update your name and contact details.</CardDescription>
                                        </CardHeader>
                                        <CardContent className="grid gap-4">
                                            <div className="grid gap-4 sm:grid-cols-3">
                                                <div className="grid gap-2">
                                                    <Label htmlFor="first_name">First Name *</Label>
                                                    <Input id="first_name" defaultValue={auth.user.first_name} name="first_name" required autoComplete="given-name" placeholder="First name" className={settingsFieldClassName} />
                                                    <InputError message={errors.first_name} />
                                                </div>

                                                <div className="grid gap-2">
                                                    <Label htmlFor="middle_name">Middle Name</Label>
                                                    <Input id="middle_name" defaultValue={auth.user.middle_name ?? ''} name="middle_name" autoComplete="additional-name" placeholder="Middle name" className={settingsFieldClassName} />
                                                    <InputError message={errors.middle_name} />
                                                </div>

                                                <div className="grid gap-2">
                                                    <Label htmlFor="last_name">Last Name *</Label>
                                                    <Input id="last_name" defaultValue={auth.user.last_name} name="last_name" required autoComplete="family-name" placeholder="Last name" className={settingsFieldClassName} />
                                                    <InputError message={errors.last_name} />
                                                </div>
                                            </div>

                                            <div className="grid gap-2">
                                                <Label htmlFor="contact_number">Contact Number *</Label>
                                                <Input id="contact_number" type="tel" defaultValue={auth.user.contact_number ?? ''} name="contact_number" required autoComplete="tel" placeholder="09XXXXXXXXX or +63 9XXXXXXXXX" className={settingsFieldClassName} />
                                                <InputError message={errors.contact_number} />
                                            </div>
                                        </CardContent>
                                    </Card>

                                    <Card className="border border-border bg-card shadow-none dark:bg-neutral-700">
                                        <CardHeader>
                                            <CardTitle>Account information</CardTitle>
                                            <CardDescription>Account identifiers and assigned access roles.</CardDescription>
                                        </CardHeader>
                                        <CardContent className="grid gap-4">
                                            {(auth.user.roles ?? []).some((r) => (r.name ?? '').trim().toLowerCase() === 'student') && (
                                                <div className="grid gap-2">
                                                    <Label htmlFor="student_id">Student ID</Label>
                                                    <Input id="student_id" defaultValue={auth.user.student_id ?? ''} disabled readOnly placeholder="2023-00800" className={settingsFieldClassName} />
                                                </div>
                                            )}
                                            {(auth.user.roles ?? []).some((r) => (r.name ?? '').trim().toLowerCase() === 'faculty') && (
                                                <div className="grid gap-2">
                                                    <Label htmlFor="faculty_id">Faculty ID</Label>
                                                    <Input id="faculty_id" defaultValue={auth.user.faculty_id ?? ''} disabled readOnly placeholder="e.g., USeP-XXXXX" className={settingsFieldClassName} />
                                                </div>
                                            )}

                                            <div className="grid gap-2">
                                                <Label htmlFor="email">Email address</Label>
                                                <Input id="email" type="email" defaultValue={auth.user.email} disabled readOnly placeholder="email@usep.edu.ph" className={settingsFieldClassName} />
                                            </div>

                                           <div className="grid gap-2">
                                                <Label>Roles</Label>
                                                <div className="flex min-h-10 flex-wrap items-center gap-2">
                                                    {(() => {
                                                        const roles = (auth.user.roles ?? []).map((r) => ({
                                                            id: r.id,
                                                            name: (r.name ?? '').trim(),
                                                        }));
                                                        if (!roles.length) {
                                                            return <Badge variant="outline">No role assigned</Badge>;
                                                        }
                                                        const variantFor = (roleName: string): 'default' | 'outline' | 'secondary' => {
                                                            const n = roleName.toLowerCase();
                                                            if (n === 'administrator') return 'default';
                                                            if (n === 'student') return 'outline';
                                                            return 'secondary';
                                                        };
                                                        return roles.map((role) => {
                                                            const isAdmin = role.name.toLowerCase() === 'administrator';

                                                            return (
                                                                <Badge
                                                                    key={role.id}
                                                                    variant={variantFor(role.name)}
                                                                    className={`dark:border-[#00509d] dark:bg-[#00509d] dark:text-white dark:hover:bg-[#00447f] ${isAdmin ? 'border-transparent bg-[#003566] text-white hover:bg-[#003566]' : ''}`}
                                                                >
                                                                    {role.name}
                                                                </Badge>
                                                            );
                                                        });
                                                    })()}
                                                </div>
                                            </div>
                                        </CardContent>
                                    </Card>
                                </div>

                                {isFacultyUser && (
                                    <Card className="border border-border bg-card shadow-none dark:bg-neutral-700">
                                        <CardHeader>
                                            <CardTitle>Professional information</CardTitle>
                                            <CardDescription>Update your faculty position, qualifications, and research profile.</CardDescription>
                                        </CardHeader>
                                        <CardContent className="grid gap-4 md:grid-cols-2">
                                            <div className="grid gap-2">
                                                <Label htmlFor="position">Position</Label>
                                                <Input id="position" defaultValue={faculty?.position ?? ''} name="position" placeholder="e.g., Assistant Professor" className={settingsFieldClassName} />
                                                <InputError message={errors.position} />
                                            </div>

                                            <div className="grid gap-2">
                                                <Label htmlFor="designation">Designation</Label>
                                                <Input id="designation" defaultValue={faculty?.designation ?? ''} name="designation" placeholder="e.g., Department Chair" className={settingsFieldClassName} />
                                                <InputError message={errors.designation} />
                                            </div>

                                            <div className="grid gap-2 md:col-span-2">
                                                <Label htmlFor="orcid">ORCID</Label>
                                                <Input id="orcid" defaultValue={faculty?.orcid ?? ''} name="orcid" placeholder="0000-0002-1825-0097" className={settingsFieldClassName} />
                                                <InputError message={errors.orcid} />
                                            </div>

                                            <div className="grid gap-2">
                                                <Label htmlFor="educational_attainment">Educational Attainment</Label>
                                                <Textarea id="educational_attainment" defaultValue={faculty?.educational_attainment ?? ''} name="educational_attainment" placeholder="e.g., PhD in Computer Science" rows={4} className={settingsFieldClassName} />
                                                <InputError message={errors.educational_attainment} />
                                            </div>

                                            <div className="grid gap-2">
                                                <Label htmlFor="field_of_specialization">Field of Specialization</Label>
                                                <Textarea id="field_of_specialization" defaultValue={faculty?.field_of_specialization ?? ''} name="field_of_specialization" placeholder="e.g., Machine Learning, Data Science" rows={4} className={settingsFieldClassName} />
                                                <InputError message={errors.field_of_specialization} />
                                            </div>

                                            <div className="grid gap-2 md:col-span-2">
                                                <Label htmlFor="research_interest">Research Interests</Label>
                                                <Textarea id="research_interest" defaultValue={faculty?.research_interest ?? ''} name="research_interest" placeholder="Describe your research interests" rows={4} className={settingsFieldClassName} />
                                                <InputError message={errors.research_interest} />
                                            </div>
                                        </CardContent>
                                    </Card>
                                )}

                                <div className="flex items-center justify-start gap-4">
                                    <Button
                                        disabled={processing}
                                        className="dark:border-[#00509d] dark:bg-[#00509d] dark:text-white dark:hover:bg-[#00447f]"
                                    >
                                        Save changes
                                    </Button>
                                    <Transition
                                        show={recentlySuccessful}
                                        enter="transition ease-in-out"
                                        enterFrom="opacity-0"
                                        leave="transition ease-in-out"
                                        leaveTo="opacity-0"
                                    >
                                        <p className="text-sm text-neutral-600">Changes saved.</p>
                                    </Transition>
                                </div>
                            </>
                        )}
                    </Form>
                </div>
                <DeleteUser />
            </SettingsLayout>
        </AppLayout>
    );
}
