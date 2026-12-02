import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { CheckCircle2, ChevronDown, ChevronRight, Clock, Lock, Pencil, Power, Shield } from 'lucide-react';
import { useMemo, useState } from 'react';

type AuditSnapshot = {
    id?: number;
    name?: string;
    email?: string;
    roles?: string[];
    role?: string | null;
};

export type ActivityEvent = {
    id: number;
    action_type: string;
    created_at: string;
    modified_by?: { id: number; first_name: string; middle_name?: string | null; last_name: string; role?: string | null } | string | null;
    old_values?: Record<string, any>;
    new_values?: Record<string, any>;
    metadata?: Record<string, any> & {
        actor_snapshot?: AuditSnapshot;
        target_snapshot?: AuditSnapshot;
    };
    research_title?: string;
};

type GroupedEvent = {
    id: string;
    timestamp: string;
    events: ActivityEvent[];
    isGrouped: boolean;
};

interface ActivityTimelineProps {
    events: ActivityEvent[];
    userId: number;
    fullHistoryHref?: string;
    title?: string;
    emptyTitle?: string;
    emptyDescription?: string;
    formatTitle?: (event: ActivityEvent) => string;
}

/**
 * Group related events by timestamp (within 5 seconds) and action context
 * This creates logical "actions" where a user edit might affect multiple tables
 */
function groupRelatedEvents(events: ActivityEvent[]): GroupedEvent[] {
    const sorted = [...events].sort((a, b) => new Date(b.created_at).getTime() - new Date(a.created_at).getTime());
    const groups: GroupedEvent[] = [];
    const groupTimeThresholdMs = 5000; // 5 seconds
    let currentGroup: ActivityEvent[] | null = null;
    let lastTimestamp = 0;

    for (const event of sorted) {
        const eventTime = new Date(event.created_at).getTime();
        const timeDiff = Math.abs(eventTime - lastTimestamp);

        // Check if event should be grouped with previous
        const shouldGroup = currentGroup && timeDiff < groupTimeThresholdMs && currentGroup[0].action_type === event.action_type;

        if (shouldGroup && currentGroup) {
            currentGroup.push(event);
        } else {
            // Save previous group if exists
            if (currentGroup && currentGroup.length > 0) {
                const timestamp = currentGroup[currentGroup.length - 1].created_at;
                groups.push({
                    id: `group-${timestamp}-${currentGroup[0].id}`,
                    timestamp,
                    events: currentGroup,
                    isGrouped: currentGroup.length > 1,
                });
            }
            // Start new group
            currentGroup = [event];
            lastTimestamp = eventTime;
        }
    }

    // Don't forget last group
    if (currentGroup && currentGroup.length > 0) {
        const timestamp = currentGroup[currentGroup.length - 1].created_at;
        groups.push({
            id: `group-${timestamp}-${currentGroup[0].id}`,
            timestamp,
            events: currentGroup,
            isGrouped: currentGroup.length > 1,
        });
    }

    return groups;
}

const FIELD_LABELS: Record<string, string> = {
    first_name: 'First Name',
    middle_name: 'Middle Name',
    last_name: 'Last Name',
    email: 'Email',
    contact_number: 'Contact Number',
    student_id: 'Student ID',
    faculty_id: 'Faculty ID',
    roles: 'Roles',
    status: 'Status',
    research_title: 'Title',
    adviser: 'Adviser',
    program: 'Program',
    completed_month: 'Completed Month',
    completed_year: 'Completed Year',
    research_abstract: 'Abstract',
    manuscript_available: 'Manuscript',
    manuscript_file: 'Manuscript File',
    hardbound_location: 'Hardbound Location',
    available_in_main_library: 'Main Library Availability',
    available_in_cic_library: 'CIC Library Availability',
    physical_attributes: 'Physical Availability',
    manuscript_unavailable: 'Manuscript Availability',
    panelists_unavailable: 'Panelist Information',
    metadata_values: 'Research Metadata',
    alignment_entries: 'Research Alignment',
    term: 'Term',
    value: 'Value',
    scheme: 'Scheme',
};

function humanizeFieldName(key: string): string {
    return (
        FIELD_LABELS[key] ??
        key
            .replace(/([a-z0-9])([A-Z])/g, '$1 $2')
            .replace(/_/g, ' ')
            .replace(/\b\w/g, (letter) => letter.toUpperCase())
    );
}

function formatAbsolute(ts: string): string {
    const date = new Date(ts);
    return date.toLocaleString('en-US', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        timeZoneName: 'short',
    });
}

function formatEventTitle(event: ActivityEvent): string {
    const type = event.action_type;
    if (type === 'create_user') return 'Account created';
    if (type === 'update_user') {
        const added = event.metadata?.added_roles ?? event.metadata?.roles_added;
        const removed = event.metadata?.removed_roles ?? event.metadata?.roles_removed;
        if (Array.isArray(added) && added.length > 0) return 'Roles changed';
        if (Array.isArray(removed) && removed.length > 0) return 'Roles changed';
        return 'Profile updated';
    }
    if (type === 'deactivate_user') return 'Status changed';
    return type.replace(/_/g, ' ');
}

function formatEventDescription(event: ActivityEvent): string {
    const type = event.action_type;
    if (type === 'create_user') return 'Account created';

    if (type === 'deactivate_user') {
        const prev = event.old_values?.status;
        const next = event.new_values?.status;
        if (prev !== undefined && next !== undefined) {
            return `Status: ${String(prev)} → ${String(next)}`;
        }
        return 'Status changed';
    }

    if (type === 'update_user') {
        const added = event.metadata?.added_roles ?? event.metadata?.roles_added;
        const removed = event.metadata?.removed_roles ?? event.metadata?.roles_removed;
        if (Array.isArray(added) && added.length > 0) {
            return `Added: ${added.join(', ')}`;
        }
        if (Array.isArray(removed) && removed.length > 0) {
            return `Removed: ${removed.join(', ')}`;
        }

        // Field diffs
        const newVals = event.new_values ?? {};
        const keys = Object.keys(newVals).filter((k) => !['updated_at', 'created_at'].includes(k));
        if (keys.length === 0) return 'Profile updated';
        const show = keys.slice(0, 3);
        const parts = show.map((k) => {
            const label = humanizeFieldName(k);
            const oldVal = event.old_values?.[k];
            const newVal = newVals?.[k];
            if (oldVal !== undefined) return `${label}: ${String(oldVal)} → ${String(newVal)}`;
            return `Updated: ${label}`;
        });
        return parts.join('; ');
    }

    return type.replace(/_/g, ' ');
}

function formatValueForDisplay(val: any): string {
    if (val === null || val === undefined || val === '') return 'None';
    if (typeof val === 'boolean') return val ? 'Yes' : 'No';
    if (Array.isArray(val)) {
        if (val.length === 0) return 'None';
        return val.map((item) => formatValueForDisplay(item)).join('; ');
    }
    if (typeof val === 'object') {
        return Object.entries(val)
            .map(([key, value]) => `${humanizeFieldName(key)}: ${formatValueForDisplay(value)}`)
            .join('; ');
    }
    return String(val);
}

function getActorDisplay(event: ActivityEvent): { label: string; isDeleted: boolean } {
    if (typeof event.modified_by === 'string') {
        return { label: event.modified_by, isDeleted: false };
    }

    const snapshot = event.metadata?.actor_snapshot as AuditSnapshot | undefined;
    if (snapshot?.name) {
        return { label: snapshot.role ? `${snapshot.name} (${snapshot.role})` : snapshot.name, isDeleted: !event.modified_by };
    }

    if (event.modified_by) {
        const { first_name, middle_name, last_name, role } = event.modified_by;
        const name = [first_name, middle_name, last_name].filter(Boolean).join(' ');
        return { label: role ? `${name} (${role})` : name, isDeleted: false };
    }

    return { label: 'System', isDeleted: false };
}

function formatTimestamp(ts: string): string {
    const date = new Date(ts);
    const now = new Date();
    const diffMs = now.getTime() - date.getTime();
    const diffMins = Math.floor(diffMs / 60000);
    const diffHours = Math.floor(diffMs / 3600000);
    const diffDays = Math.floor(diffMs / 86400000);

    if (diffMins < 1) return 'just now';
    if (diffMins < 60) return `${diffMins}m ago`;
    if (diffHours < 24) return `${diffHours}h ago`;
    if (diffDays < 30) return `${diffDays}d ago`;

    return date.toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: date.getFullYear() !== now.getFullYear() ? 'numeric' : undefined,
        hour: 'numeric',
        minute: '2-digit',
    });
}

function getEventIcon(event: ActivityEvent) {
    const type = event.action_type;
    if (type === 'create_user') return <CheckCircle2 className="h-4 w-4 text-blue-500" />;
    if (type === 'update_user') {
        const added = event.metadata?.added_roles ?? event.metadata?.roles_added;
        const removed = event.metadata?.removed_roles ?? event.metadata?.roles_removed;
        if ((Array.isArray(added) && added.length > 0) || (Array.isArray(removed) && removed.length > 0)) {
            return <Shield className="h-4 w-4 text-amber-500" />;
        }
        return <Pencil className="h-4 w-4 text-indigo-500" />;
    }
    if (type === 'deactivate_user') return <Power className="h-4 w-4 text-teal-500" />;
    return <Clock className="h-4 w-4 text-gray-400" />;
}

function renderEventDetails(event: ActivityEvent) {
    const note = typeof event.metadata?.note === 'string' ? event.metadata.note.trim() : '';
    const reason = typeof event.metadata?.reason === 'string' ? event.metadata.reason.trim() : '';

    return (
        <>
            {note !== '' && (
                <div className="break-words text-muted-foreground">
                    <span className="font-medium text-foreground">Note:</span> {note}
                </div>
            )}
            {reason !== '' && (
                <div className="break-words text-muted-foreground">
                    <span className="font-medium text-foreground">Reason:</span> {reason}
                </div>
            )}

            {/* Roles metadata first */}
            {Array.isArray(event.metadata?.roles_added) && event.metadata!.roles_added!.length > 0 && (
                <div className="break-words text-muted-foreground">
                    <span className="font-medium text-foreground">Added:</span> {event.metadata!.roles_added!.join(', ')}
                </div>
            )}
            {Array.isArray(event.metadata?.roles_removed) && event.metadata!.roles_removed!.length > 0 && (
                <div className="break-words text-muted-foreground">
                    <span className="font-medium text-foreground">Removed:</span> {event.metadata!.roles_removed!.join(', ')}
                </div>
            )}
            {Array.isArray(event.metadata?.added_roles) && event.metadata!.added_roles!.length > 0 && (
                <div className="break-words text-muted-foreground">
                    <span className="font-medium text-foreground">Added:</span> {event.metadata!.added_roles!.join(', ')}
                </div>
            )}
            {Array.isArray(event.metadata?.removed_roles) && event.metadata!.removed_roles!.length > 0 && (
                <div className="break-words text-muted-foreground">
                    <span className="font-medium text-foreground">Removed:</span> {event.metadata!.removed_roles!.join(', ')}
                </div>
            )}

            {/* Field diffs */}
            {event.new_values &&
                Object.keys(event.new_values).length > 0 &&
                Object.keys(event.new_values)
                    .filter((k) => !['updated_at', 'created_at'].includes(k))
                    .map((key) => {
                        const label = humanizeFieldName(key);
                        const oldVal = event.old_values?.[key];
                        const newVal = event.new_values?.[key];
                        const displayOld = oldVal !== undefined ? formatValueForDisplay(oldVal) : undefined;
                        const displayNew = newVal !== undefined ? formatValueForDisplay(newVal) : undefined;
                        return (
                            <div key={key} className="overflow-hidden break-words text-muted-foreground">
                                <span className="font-medium text-foreground">{label}:</span>{' '}
                                <span className="break-all">{displayOld !== undefined ? `${displayOld} → ${displayNew}` : 'Updated'}</span>
                            </div>
                        );
                    })}
        </>
    );
}

function hasEventDetails(event: ActivityEvent): boolean {
    const note = event.metadata?.note;
    const reason = event.metadata?.reason;

    return (
        (typeof note === 'string' && note.trim() !== '') ||
        (typeof reason === 'string' && reason.trim() !== '') ||
        (Array.isArray(event.metadata?.roles_added) && event.metadata.roles_added.length > 0) ||
        (Array.isArray(event.metadata?.roles_removed) && event.metadata.roles_removed.length > 0) ||
        (Array.isArray(event.metadata?.added_roles) && event.metadata.added_roles.length > 0) ||
        (Array.isArray(event.metadata?.removed_roles) && event.metadata.removed_roles.length > 0) ||
        Boolean(event.new_values && Object.keys(event.new_values).some((key) => !['updated_at', 'created_at'].includes(key)))
    );
}

export default function ActivityTimeline({
    events,
    userId,
    fullHistoryHref,
    title = 'System Activity — read-only',
    emptyTitle = 'System Activity',
    emptyDescription = 'No activity recorded yet',
    formatTitle = formatEventTitle,
}: ActivityTimelineProps) {
    const grouped = useMemo(() => {
        return groupRelatedEvents(events);
    }, [events]);

    const [expandedGroups, setExpandedGroups] = useState<Set<string>>(new Set());

    const toggleGroup = (groupId: string) => {
        const next = new Set(expandedGroups);
        if (next.has(groupId)) {
            next.delete(groupId);
        } else {
            next.add(groupId);
        }
        setExpandedGroups(next);
    };

    const [isExpanded, setIsExpanded] = useState(false);
    const defaultCount = 5;
    const expandedCount = 15;
    const displayGroups = isExpanded ? grouped.slice(0, expandedCount) : grouped.slice(0, defaultCount);
    const hasMore = grouped.length > displayGroups.length;

    if (!events || events.length === 0) {
        return (
            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <Lock className="h-5 w-5" />
                        {emptyTitle}
                    </CardTitle>
                    <CardDescription>{emptyDescription}</CardDescription>
                </CardHeader>
            </Card>
        );
    }

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    <Lock className="h-5 w-5" />
                    {title}
                </CardTitle>
                <CardDescription>Newest to oldest · {grouped.length} action(s)</CardDescription>
            </CardHeader>
            <CardContent className="space-y-4">
                <div className="relative space-y-4">
                    {/* Vertical timeline line */}
                    {displayGroups.length > 1 && <div className="absolute top-6 bottom-0 left-1.5 w-0.5 bg-border" />}

                    {displayGroups.map((group) => (
                        <div key={group.id}>
                            {/* Main group entry */}
                            <div className="relative flex gap-4">
                                {/* Timeline dot */}
                                <div className="relative z-10 mt-1">
                                    <div className="flex h-4 w-4 items-center justify-center rounded-full border-2 border-background bg-white">
                                        {getEventIcon(group.events[0])}
                                    </div>
                                </div>

                                {/* Event content */}
                                <div className="flex-1 pb-4">
                                    <div
                                        className={`flex flex-col gap-1 ${group.isGrouped ? 'cursor-pointer rounded p-2 hover:bg-muted' : ''}`}
                                        onClick={() => group.isGrouped && toggleGroup(group.id)}
                                    >
                                        <div className="flex items-center gap-2">
                                            {group.isGrouped && (
                                                <ChevronRight
                                                    className={`h-4 w-4 flex-shrink-0 text-muted-foreground transition-transform ${expandedGroups.has(group.id) ? 'rotate-90' : ''}`}
                                                />
                                            )}
                                            <div className="min-w-0 flex-1">
                                                <p className="text-xs leading-tight font-medium md:text-sm">
                                                    {formatTitle(group.events[0])}
                                                    {group.isGrouped && (
                                                        <span className="ml-1 text-xs text-muted-foreground md:ml-2">
                                                            ({group.events.length} changes)
                                                        </span>
                                                    )}
                                                </p>
                                            </div>
                                        </div>
                                        <p className="ml-6 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                            {(() => {
                                                const actor = getActorDisplay(group.events[0]);
                                                return (
                                                    <>
                                                        <span className="break-words">by {actor.label}</span>
                                                        {actor.isDeleted && (
                                                            <span className="rounded-full border border-amber-200 bg-amber-100 px-2 py-0.5 text-[11px] font-medium text-amber-800">
                                                                Deleted user
                                                            </span>
                                                        )}
                                                    </>
                                                );
                                            })()}
                                            <span className="text-muted-foreground">•</span>
                                            <span title={formatAbsolute(group.events[0].created_at)}>
                                                {formatTimestamp(group.events[0].created_at)}
                                            </span>
                                        </p>

                                        {/* Summary for grouped events */}
                                        {group.isGrouped && !expandedGroups.has(group.id) && (
                                            <div className="mt-1 ml-6 text-xs text-muted-foreground">
                                                <span className="italic">Click to expand all changes...</span>
                                            </div>
                                        )}

                                        {/* Show changed fields on hover/expanded - single event */}
                                        {!group.isGrouped && hasEventDetails(group.events[0]) && (
                                            <div className="mt-2 ml-6 min-w-0 space-y-1 overflow-hidden rounded bg-muted p-2 text-xs">
                                                {renderEventDetails(group.events[0])}
                                            </div>
                                        )}
                                    </div>
                                </div>
                            </div>

                            {/* Expanded grouped events */}
                            {group.isGrouped && expandedGroups.has(group.id) && (
                                <div className="mb-4 ml-12 space-y-3 border-l-2 border-border pl-4">
                                    {group.events.map((event, idx) => (
                                        <div key={event.id} className="min-w-0 rounded bg-muted/50 p-2">
                                            <p className="mb-1 text-xs font-medium break-words">
                                                {formatTitle(event)}
                                                <span className="ml-2 font-normal text-muted-foreground">{formatTimestamp(event.created_at)}</span>
                                            </p>
                                            <div className="space-y-1 border-l border-border pl-2 text-xs">{renderEventDetails(event)}</div>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    ))}
                </div>

                {(hasMore || isExpanded) && (
                    <Button variant="ghost" size="sm" onClick={() => setIsExpanded(!isExpanded)} className="w-full text-xs">
                        {isExpanded ? 'Show less' : `Show more (${Math.min(grouped.length - defaultCount, expandedCount - defaultCount)})`}
                        <ChevronDown className={`ml-2 h-3 w-3 transition-transform ${isExpanded ? 'rotate-180' : ''}`} />
                    </Button>
                )}
            </CardContent>
        </Card>
    );
}
