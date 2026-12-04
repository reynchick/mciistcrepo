import { cn } from "@/lib/utils";
import { UserRound } from "lucide-react";

type PlaceholderSize = 'sm' | 'md' | 'lg';

const placeholderClasses: Record<PlaceholderSize, string> = {
    sm: 'size-4',
    md: 'size-5',
    lg: 'size-7',
};

export function FacultyPhotoPlaceholder({ size = 'md' }: { size?: PlaceholderSize }) {
    return (
        <UserRound
            aria-hidden="true"
            className={placeholderClasses[size]}
            strokeWidth={1.5}
        />
    );
}

interface Props {
    imageUrl?: string | null;
    size?: 'sm' | 'lg' | 'xl';
    /**
     * 'circle' (default): small round avatar, as before.
     * 'fill': the photo covers the entire rectangle it is placed in
     *         (use this on the faculty details page).
     */
    shape?: 'circle' | 'fill';
    className?: string;
}

export default function FacultyPhoto({ imageUrl, size = 'lg', shape = 'circle', className }: Props) {
    const sizeClasses = {
        sm: 'h-10 w-10',
        lg: 'h-16 w-16',
        xl: 'h-24 w-24'
    };

    if (shape === 'fill') {
        return (
            <div
                className={cn(
                    "relative aspect-[4/5] w-full overflow-hidden rounded-2xl bg-slate-100 dark:bg-slate-900",
                    className
                )}
            >
                {imageUrl ? (
                    <img
                        src={`/storage/${imageUrl}`}
                        alt="Faculty Profile"
                        className="absolute inset-0 h-full w-full object-cover object-top"
                    />
                ) : (
                    <div className="flex h-full w-full items-center justify-center text-slate-400 dark:text-slate-500">
                        <FacultyPhotoPlaceholder size="lg" />
                    </div>
                )}
            </div>
        );
    }

    return (
        <div
            className={cn(
                "overflow-hidden rounded-full border border-slate-200 bg-slate-100 flex-shrink-0 dark:border-slate-700 dark:bg-slate-800",
                sizeClasses[size],
                className
            )}
        >
            {imageUrl ? (
                <img
                    src={`/storage/${imageUrl}`}
                    alt="Faculty Profile"
                    className="h-full w-full object-cover"
                />
            ) : (
                <div className="flex h-full items-center justify-center text-slate-400 dark:text-slate-500">
                    <FacultyPhotoPlaceholder size={size === 'sm' ? 'sm' : size === 'xl' ? 'lg' : 'md'} />
                </div>
            )}
        </div>
    );
}