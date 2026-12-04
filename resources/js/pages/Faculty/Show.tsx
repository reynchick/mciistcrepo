
import { useEffect, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import AppLayout from '@/layouts/app/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Pencil, Trash2 } from 'lucide-react';
import { usePermissions } from '@/hooks/use-permissions';
import FacultyEditModal from '@/components/faculty/faculty-edit-modal';
import DeleteModal from '@/components/modals/delete-modal';
import { type SharedData } from '@/types';

interface Faculty {
    id: number;
    faculty_id: string;
    first_name: string;
    middle_name?: string;
    last_name: string;
    position?: string;
    designation?: string;
    email?: string;
    orcid?: string;
    contact_number?: string;
    educational_attainment?: string;
    field_of_specialization?: string;
    research_interest?: string;
    photo_url?: string;
    profile_photo?: string;
    profile_picture?: string;
    photo?: string;
    image?: string;
    avatar?: string;
    created_at: string;
    updated_at: string;
}

interface Props {
    faculty: Faculty;
}

/* ---------- helpers ---------- */

const cardCls = '';

function Field({
    label,
    children,
    className = '',
}: {
    label: string;
    children: React.ReactNode;
    className?: string;
}) {
    return (
        <div className={`min-w-0 ${className}`}>
            <p className="text-sm font-medium text-muted-foreground">{label}</p>
            <div className="text-base">{children}</div>
        </div>
    );
}

const Empty = ({ text = 'Not provided' }: { text?: string }) => (
    <span className="text-muted-foreground">{text}</span>
);

export default function FacultyShow({ faculty }: Props) {
    // Resolve the session's active role.
    const { isAdmin: isAdminRole, isFaculty } = usePermissions();
    const { auth } = usePage<SharedData>().props;
    const isAdmin = isAdminRole();
    const isOwnFacultyProfile =
        isFaculty() &&
        !!auth.user.faculty_id &&
        auth.user.faculty_id === faculty.faculty_id;
    const canEdit = isAdmin || isOwnFacultyProfile;

    const [editOpen, setEditOpen] = useState(false);
    const [deleteOpen, setDeleteOpen] = useState(false);
    const [deleting, setDeleting] = useState(false);

    // Delete faculty using the custom confirmation modal.
    const handleDelete = () => {
        if (deleting) return;

        setDeleting(true);

        router.delete(`/faculty/${faculty.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                setDeleteOpen(false);
            },
            onFinish: () => {
                setDeleting(false);
            },
        });
    };

    const formatDate = (dateString: string) =>
        new Date(dateString).toLocaleDateString('en-US', {
            year: 'numeric',
            month: 'long',
            day: 'numeric',
        });

    const getFullName = () => {
        let name = faculty.first_name;

        if (faculty.middle_name) {
            name += ` ${faculty.middle_name}`;
        }

        name += ` ${faculty.last_name}`;

        return name;
    };

    const initials = `${faculty.first_name?.[0] ?? ''}${faculty.last_name?.[0] ?? ''}`.toUpperCase();

    // Resolve faculty photo.
    const rawPhoto =
        faculty.photo_url ??
        faculty.profile_photo ??
        faculty.profile_picture ??
        faculty.photo ??
        faculty.image ??
        faculty.avatar;

    const photoSrc = (() => {
        if (!rawPhoto) return null;

        const isAbsolute =
            /^(https?:)?\/\//.test(rawPhoto) || rawPhoto.startsWith('/');

        const base = isAbsolute ? rawPhoto : `/storage/${rawPhoto}`;
        const v = new Date(faculty.updated_at).getTime();

        return `${base}${base.includes('?') ? '&' : '?'}v=${v}`;
    })();

    const [imgFailed, setImgFailed] = useState(false);

    useEffect(() => {
        setImgFailed(false);
    }, [photoSrc]);

    const academicTabs = [
        {
            key: 'education',
            label: 'Educational Attainment',
            value: faculty.educational_attainment,
        },
        {
            key: 'specialization',
            label: 'Field of Specialization',
            value: faculty.field_of_specialization,
        },
        {
            key: 'research',
            label: 'Research Interests',
            value: faculty.research_interest,
        },
    ] as const;

    const [academicTab, setAcademicTab] =
        useState<(typeof academicTabs)[number]['key']>('education');

    const activeAcademic =
        academicTabs.find((t) => t.key === academicTab) ?? academicTabs[0];

    return (
        <AppLayout title={`${getFullName()} - Faculty Details`}>
            <Head title={`${getFullName()} - Faculty Details`} />

            <div className="space-y-3">
                <div className="grid grid-cols-1 gap-3 lg:grid-cols-[17rem_minmax(0,1fr)]">

                    {/* Profile Picture */}
                    <Card className={`${cardCls} gap-0 overflow-hidden py-0 lg:col-start-1 lg:row-start-1 lg:row-span-2`}>
                        <CardContent className="relative min-h-[22rem] flex-1 p-0">
                            {photoSrc && !imgFailed ? (
                                <img
                                    key={photoSrc}
                                    src={photoSrc}
                                    alt={getFullName()}
                                    onError={() => setImgFailed(true)}
                                    className="absolute inset-0 h-full w-full object-cover object-top"
                                />
                            ) : (
                                <div className="absolute inset-0 flex items-center justify-center bg-muted text-5xl font-semibold text-muted-foreground">
                                    {initials}
                                </div>
                            )}

                            {canEdit && (
                                <>
                                    <div className="pointer-events-none absolute inset-x-0 bottom-0 h-24 bg-gradient-to-t from-black/50 to-transparent" />

                                    <div className="absolute bottom-3 left-3 flex items-center gap-2">
                                        {canEdit && (
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                title="Edit"
                                                aria-label="Edit faculty"
                                                className="h-9 w-9 rounded-full bg-white/90 text-slate-700 shadow-sm backdrop-blur hover:bg-white hover:text-slate-900"
                                                onClick={() => setEditOpen(true)}
                                            >
                                                <Pencil className="h-4 w-4" />
                                            </Button>
                                        )}

                                        {isAdmin && (
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                onClick={() => setDeleteOpen(true)}
                                                title="Delete"
                                                aria-label="Delete faculty"
                                                className="h-9 w-9 rounded-full bg-white/90 text-red-600 shadow-sm backdrop-blur hover:bg-white hover:text-red-700"
                                            >
                                                <Trash2 className="h-4 w-4" />
                                            </Button>
                                        )}
                                    </div>

                                    {canEdit && (
                                        <FacultyEditModal
                                            faculty={faculty}
                                            open={editOpen}
                                            onOpenChange={setEditOpen}
                                            onSuccessHref={`/faculty/${faculty.id}`}
                                        />
                                    )}
                                </>
                            )}
                        </CardContent>
                    </Card>

                    {/* Basic Information */}
                    <Card className={`${cardCls} lg:col-start-2 lg:row-start-1`}>
                        <CardHeader>
                            <CardTitle>Basic Information</CardTitle>
                        </CardHeader>

                        <CardContent className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <Field label="Faculty ID">
                                <span className="font-bold">{faculty.faculty_id}</span>
                            </Field>

                            <Field label="Full Name">
                                <span className="font-bold">{getFullName()}</span>
                            </Field>

                            <Field label="Position">
                                {faculty.position ? (
                                    <Badge variant="secondary">{faculty.position}</Badge>
                                ) : (
                                    <Empty text="Not specified" />
                                )}
                            </Field>

                            <Field label="Designation" className="sm:col-span-3">
                                {faculty.designation ? (
                                    <Badge
                                        variant="outline"
                                        className="max-w-full whitespace-normal break-words text-left"
                                    >
                                        {faculty.designation}
                                    </Badge>
                                ) : (
                                    <Empty text="Not specified" />
                                )}
                            </Field>
                        </CardContent>
                    </Card>

                    {/* Contact Information */}
                    <Card className={`${cardCls} lg:col-start-2 lg:row-start-2`}>
                        <CardHeader>
                            <CardTitle>Contact Information</CardTitle>
                        </CardHeader>

                        <CardContent className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <Field label="Email Address">
                                {faculty.email ? (
                                    <a
                                        href={`mailto:${faculty.email}`}
                                        className="break-all text-blue-600 hover:underline"
                                    >
                                        {faculty.email}
                                    </a>
                                ) : (
                                    <Empty />
                                )}
                            </Field>

                            <div className="contents">
                                <Field label="Contact Number">
                                    {faculty.contact_number ? (
                                        <a
                                            href={`tel:${faculty.contact_number}`}
                                            className="hover:underline"
                                        >
                                            {faculty.contact_number}
                                        </a>
                                    ) : (
                                        <Empty />
                                    )}
                                </Field>

                                <Field label="ORCID ID">
                                    {faculty.orcid ? (
                                        <a
                                            href={`https://orcid.org/${faculty.orcid}`}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="break-all text-blue-600 hover:underline"
                                        >
                                            {faculty.orcid}
                                        </a>
                                    ) : (
                                        <Empty />
                                    )}
                                </Field>
                            </div>
                        </CardContent>
                    </Card>

                    {/* Academic Information */}
                    <Card className={`${cardCls} lg:col-start-2 lg:row-start-3`}>
                        <CardHeader>
                            <CardTitle>Academic Information</CardTitle>
                        </CardHeader>

                        <CardContent>
                            <div role="tablist" className="flex gap-6 border-b">
                                {academicTabs.map((tab) => {
                                    const active = tab.key === academicTab;

                                    return (
                                        <button
                                            key={tab.key}
                                            type="button"
                                            role="tab"
                                            aria-selected={active}
                                            onClick={() => setAcademicTab(tab.key)}
                                            className={`-mb-px border-b-2 pb-2 text-sm font-medium transition-colors ${
                                                active
                                                    ? 'border-blue-600 text-blue-600 dark:border-blue-400 dark:text-blue-400'
                                                    : 'border-transparent text-muted-foreground hover:text-foreground'
                                            }`}
                                        >
                                            {tab.label}
                                        </button>
                                    );
                                })}
                            </div>

                            <div role="tabpanel" className="pt-4 text-base">
                                {activeAcademic.value || (
                                    <Empty text="Not specified" />
                                )}
                            </div>
                        </CardContent>
                    </Card>

                    {/* Record Information */}
                    <Card className={`${cardCls} lg:col-start-1 lg:row-start-3`}>
                        <CardHeader>
                            <CardTitle>Record Information</CardTitle>
                        </CardHeader>

                        <CardContent className="space-y-4">
                            <Field label="Created">
                                <span className="text-sm">
                                    {formatDate(faculty.created_at)}
                                </span>
                            </Field>

                            <Field label="Last Updated">
                                <span className="text-sm">
                                    {formatDate(faculty.updated_at)}
                                </span>
                            </Field>
                        </CardContent>
                    </Card>
                </div>
            </div>

            {/* Faculty Delete Confirmation Card */}
            {isAdmin && (
                <DeleteModal
                    open={deleteOpen}
                    onOpenChange={setDeleteOpen}
                    title="Delete Faculty"
                    itemName={getFullName()}
                    onDelete={handleDelete}
                    isLoading={deleting}
                />
            )}
        </AppLayout>
    );
}
