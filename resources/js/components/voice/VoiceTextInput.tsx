import React, { useRef, useState } from 'react';
import { Input } from '@/components/ui/input';
import { Mic, MicOff, Loader2, ShieldAlert } from 'lucide-react';
import { cn } from '@/lib/utils';
import { useVoiceDictation, SpeechAction, dropLastSentence } from './useVoiceDictation';
import PermissionGuideDialog from '@/components/biometrics/permission-guide-dialog';

export interface VoiceTextInputProps extends Omit<React.ComponentProps<typeof Input>, 'onChange' | 'value'> {
    value: string | null | undefined;
    onChange: (value: string) => void;
    enableVoice?: boolean;
    containerClassName?: string;
}

export function VoiceTextInput({
    value,
    onChange,
    enableVoice = true,
    containerClassName,
    className,
    placeholder,
    disabled,
    ...props
}: VoiceTextInputProps) {
    const safeValue = typeof value === 'string' ? value : value == null ? '' : String(value);
    const historyRef = useRef<string[]>([]);
    const [guideOpen, setGuideOpen] = useState(false);

    const handleSpeechAction = (action: SpeechAction, spokenText = '') => {
        const text = (spokenText || '').trim();
        if (action === 'undo') {
            const previous = historyRef.current.pop();
            if (previous !== undefined) onChange(previous);
            return;
        }

        historyRef.current.push(safeValue);
        if (historyRef.current.length > 20) historyRef.current.shift();

        if (action === 'sentence') {
            onChange(dropLastSentence(safeValue));
        } else if (action === 'space') {
            onChange(`${safeValue} `);
        } else if (action === 'append' && text) {
            const joiner = safeValue && !/[\s\n]$/.test(safeValue) ? ' ' : '';
            onChange(`${safeValue}${joiner}${text}`);
        }
    };

    const voice = useVoiceDictation({
        onAction: handleSpeechAction,
    });

    const isListening = voice.listening;

    return (
        <div className={cn('relative w-full', containerClassName)}>
            <Input
                {...props}
                value={safeValue}
                disabled={disabled}
                onChange={(e) => onChange(e.target.value)}
                placeholder={isListening ? (voice.interim ? `กำลังฟัง: ${voice.interim}` : 'กำลังฟังเสียง... พูดได้เลย') : placeholder}
                className={cn(
                    'pr-10 transition-colors',
                    isListening && 'border-rose-400 bg-rose-50/30 ring-2 ring-rose-200/50',
                    className
                )}
            />
            {enableVoice && voice.isSupported && (
                <div className="absolute right-1.5 top-1/2 -translate-y-1/2 flex items-center gap-1">
                    {voice.busy ? (
                        <Loader2 className="h-4 w-4 animate-spin text-muted-foreground" />
                    ) : (
                        <button
                            type="button"
                            disabled={disabled}
                            onClick={voice.toggle}
                            title={isListening ? 'หยุดพิมพ์ด้วยเสียง' : 'คลิกเพื่อพิมพ์ด้วยเสียง'}
                            className={cn(
                                'flex h-7 w-7 items-center justify-center rounded-lg transition-all',
                                isListening
                                    ? 'bg-rose-500 text-white shadow-xs animate-pulse hover:bg-rose-600'
                                    : 'text-muted-foreground hover:bg-slate-100 hover:text-slate-800'
                            )}
                        >
                            {isListening ? <MicOff className="h-3.5 w-3.5" /> : <Mic className="h-3.5 w-3.5" />}
                        </button>
                    )}
                </div>
            )}
            {voice.error && (
                <div className="mt-1 flex flex-wrap items-center gap-2 text-xs text-rose-500">
                    <span>{voice.error}</span>
                    {voice.permissionDenied && (
                        <button
                            type="button"
                            onClick={() => setGuideOpen(true)}
                            className="inline-flex items-center gap-1 underline font-semibold text-amber-700 hover:text-amber-900"
                        >
                            <ShieldAlert className="h-3 w-3" />
                            วิธีเปิดสิทธิ์ไมค์ (Android / Apple)
                        </button>
                    )}
                </div>
            )}
            <PermissionGuideDialog
                open={guideOpen}
                onOpenChange={setGuideOpen}
                type="microphone"
                description="เปิดสิทธิ์ไมโครโฟนบน Android หรือ Apple (iPhone/iPad) เพื่อใช้พิมพ์ข้อความทางการแพทย์ด้วยเสียง"
                onRetry={async () => {
                    const ok = await voice.requestMicrophonePermission();
                    if (ok) void voice.start();
                }}
            />
        </div>
    );
}
