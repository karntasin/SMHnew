import { useMemo, useState } from 'react';
import { Building2, Check, ChevronsUpDown, X } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Command,
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
} from '@/components/ui/command';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { cn } from '@/lib/utils';

export interface DepartmentOption {
    id: number;
    name: string;
    code?: string | null;
}

interface DepartmentComboboxProps {
    departments: DepartmentOption[];
    value: string;
    onChange: (value: string) => void;
    placeholder?: string;
    searchPlaceholder?: string;
    emptyText?: string;
    allowClear?: boolean;
    disabled?: boolean;
    invalid?: boolean;
    className?: string;
}

/**
 * Searchable single-select dropdown restricted to active departments.
 */
export default function DepartmentCombobox({
    departments,
    value,
    onChange,
    placeholder = '-- เลือกหรือค้นหาหน่วยงาน / แผนก --',
    searchPlaceholder = 'พิมพ์ชื่อแผนก หรือรหัสแผนกเพื่อค้นหา...',
    emptyText = 'ไม่พบแผนกที่ค้นหา',
    allowClear = true,
    disabled = false,
    invalid = false,
    className,
}: DepartmentComboboxProps) {
    const [open, setOpen] = useState(false);

    const selectedDepartment = useMemo(
        () => departments.find((dept) => dept.name === value),
        [departments, value],
    );

    const displayLabel = selectedDepartment?.name || value;

    return (
        <div className={cn('flex items-center gap-1.5', className)}>
            <Popover open={open} onOpenChange={setOpen}>
                <PopoverTrigger asChild>
                    <Button
                        type="button"
                        variant="outline"
                        role="combobox"
                        aria-expanded={open}
                        disabled={disabled}
                        className={cn(
                            'h-10 min-w-0 flex-1 justify-between rounded-xl bg-background px-3 text-left font-normal',
                            !displayLabel && 'text-muted-foreground',
                            invalid && 'border-rose-500 focus-visible:ring-rose-500',
                        )}
                    >
                        <span className="flex min-w-0 items-center gap-2 truncate">
                            <Building2 className="h-4 w-4 shrink-0 text-muted-foreground" />
                            <span className="truncate">{displayLabel || placeholder}</span>
                            {selectedDepartment?.code && (
                                <span className="shrink-0 rounded bg-muted px-1.5 py-0.5 font-mono text-[11px] text-muted-foreground">
                                    {selectedDepartment.code}
                                </span>
                            )}
                        </span>
                        <ChevronsUpDown className="ml-2 h-4 w-4 shrink-0 opacity-50" />
                    </Button>
                </PopoverTrigger>
                <PopoverContent
                    className="w-[var(--radix-popover-trigger-width)] min-w-[280px] p-0"
                    align="start"
                >
                    <Command
                        filter={(itemValue, search) => {
                            const query = search.trim().toLowerCase();
                            if (!query) return 1;
                            return itemValue.toLowerCase().includes(query) ? 1 : 0;
                        }}
                    >
                        <CommandInput placeholder={searchPlaceholder} />
                        <CommandList>
                            <CommandEmpty>{emptyText}</CommandEmpty>
                            <CommandGroup>
                                {departments.map((dept) => {
                                    const isSelected = value === dept.name;
                                    return (
                                        <CommandItem
                                            key={dept.id}
                                            value={`${dept.name} ${dept.code ?? ''} ${dept.id}`}
                                            onSelect={() => {
                                                onChange(dept.name);
                                                setOpen(false);
                                            }}
                                        >
                                            <Check
                                                className={cn(
                                                    'mr-2 h-4 w-4 shrink-0',
                                                    isSelected ? 'opacity-100' : 'opacity-0',
                                                )}
                                            />
                                            <span className="min-w-0 flex-1 truncate">{dept.name}</span>
                                            {dept.code && (
                                                <span className="ml-2 shrink-0 font-mono text-xs text-muted-foreground">
                                                    {dept.code}
                                                </span>
                                            )}
                                        </CommandItem>
                                    );
                                })}
                            </CommandGroup>
                        </CommandList>
                    </Command>
                </PopoverContent>
            </Popover>

            {allowClear && value && !disabled && (
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    onClick={() => onChange('')}
                    title="ล้างการเลือกแผนก"
                    aria-label="ล้างการเลือกแผนก"
                    className="h-10 w-10 shrink-0 rounded-xl bg-background text-muted-foreground hover:text-rose-600"
                >
                    <X className="h-4 w-4" />
                </Button>
            )}
        </div>
    );
}
