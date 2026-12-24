import { cn } from '@/lib/utils';
import { FileText, UploadCloud, X } from 'lucide-react';
import {
    useEffect,
    useId,
    useState,
    type DragEvent,
} from 'react';

function FilePreview({ file }: { file: File }) {
    const [url, setUrl] = useState<string | null>(null);
    const isImage = file.type.startsWith('image/');

    useEffect(() => {
        if (!isImage) {
            setUrl(null);

            return;
        }

        const objectUrl = URL.createObjectURL(file);
        setUrl(objectUrl);

        return () => URL.revokeObjectURL(objectUrl);
    }, [file, isImage]);

    if (isImage && url !== null) {
        return (
            <img
                src={url}
                alt=""
                className="size-10 shrink-0 rounded-lg border border-line bg-surface-subtle object-cover"
            />
        );
    }

    return (
        <FileText
            aria-hidden="true"
            className="size-4 shrink-0 text-electric-600"
        />
    );
}

interface FileUploadProps {
    id?: string;
    name?: string;
    accept?: string;
    multiple?: boolean;
    disabled?: boolean;
    label?: string;
    hint?: string;
    error?: string | null;
    files?: File[];
    onChange: (files: File[]) => void;
    className?: string;
}

function formatBytes(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(0)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

export function FileUpload({
    id,
    name,
    accept,
    multiple = false,
    disabled = false,
    label = 'Drop a file here, or browse',
    hint,
    error,
    files = [],
    onChange,
    className,
}: FileUploadProps) {
    const generatedId = useId();
    const inputId = id ?? generatedId;
    const [isDragging, setIsDragging] = useState(false);
    const errorId = `${inputId}-error`;
    const hintId = `${inputId}-hint`;

    const emitFiles = (list: FileList | null) => {
        if (!list || list.length === 0) {
            return;
        }

        const next = Array.from(list);
        onChange(multiple ? next : next.slice(0, 1));
    };

    const handleDrop = (event: DragEvent<HTMLLabelElement>) => {
        event.preventDefault();
        setIsDragging(false);

        if (disabled) {
            return;
        }

        emitFiles(event.dataTransfer.files);
    };

    const removeAt = (index: number) => {
        onChange(files.filter((_, fileIndex) => fileIndex !== index));
    };

    return (
        <div data-slot="file-upload" className={cn('grid gap-2', className)}>
            <label
                htmlFor={inputId}
                onDragOver={(event) => {
                    event.preventDefault();

                    if (!disabled) {
                        setIsDragging(true);
                    }
                }}
                onDragLeave={() => setIsDragging(false)}
                onDrop={handleDrop}
                className={cn(
                    'flex cursor-pointer flex-col items-center justify-center gap-2 rounded-2xl border border-dashed px-6 py-7 text-center transition-[border-color,background-color,box-shadow] duration-200',
                    'has-[:focus-visible]:border-electric-500 has-[:focus-visible]:ring-4 has-[:focus-visible]:ring-electric-500/14',
                    isDragging
                        ? 'border-electric-500 bg-electric-50'
                        : 'border-line-strong bg-surface-subtle/70 hover:border-electric-400 hover:bg-electric-50/40',
                    disabled && 'pointer-events-none cursor-not-allowed opacity-55',
                    error && 'border-danger-500 bg-danger-50/40',
                )}
            >
                <input
                    id={inputId}
                    name={name}
                    type="file"
                    accept={accept}
                    multiple={multiple}
                    disabled={disabled}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={
                        error ? errorId : hint ? hintId : undefined
                    }
                    className="sr-only"
                    onChange={(event) => {
                        emitFiles(event.target.files);
                        event.target.value = '';
                    }}
                />
                <span
                    className={cn(
                        'flex size-11 items-center justify-center rounded-2xl text-electric-600 ring-1 ring-electric-100',
                        isDragging ? 'bg-surface' : 'bg-electric-50',
                    )}
                >
                    <UploadCloud aria-hidden="true" className="size-5" />
                </span>
                <span className="font-display text-[15px] font-semibold text-ink">
                    {label}
                </span>
                {hint && (
                    <span id={hintId} className="text-xs leading-relaxed text-muted">
                        {hint}
                    </span>
                )}
            </label>

            {files.length > 0 && (
                <ul className="grid gap-2" aria-label="Selected files">
                    {files.map((file, index) => (
                        <li
                            key={`${file.name}-${file.size}-${index}`}
                            className="flex items-center gap-3 rounded-xl border border-line bg-surface px-3.5 py-2.5"
                        >
                            <FilePreview file={file} />
                            <span className="min-w-0 flex-1 truncate text-sm font-medium text-ink">
                                {file.name}
                            </span>
                            <span className="shrink-0 font-mono text-[11px] text-muted">
                                {formatBytes(file.size)}
                            </span>
                            <button
                                type="button"
                                disabled={disabled}
                                onClick={() => removeAt(index)}
                                aria-label={`Remove ${file.name}`}
                                className="inline-flex size-7 shrink-0 items-center justify-center rounded-full text-muted transition-colors hover:bg-danger-50 hover:text-danger-600 disabled:pointer-events-none disabled:opacity-50"
                            >
                                <X aria-hidden="true" className="size-3.5" />
                            </button>
                        </li>
                    ))}
                </ul>
            )}

            {error && (
                <p
                    id={errorId}
                    role="alert"
                    className="text-[13px] leading-snug font-medium text-danger-600"
                >
                    {error}
                </p>
            )}
        </div>
    );
}
