import React, { useState } from 'react';
import { Mic, ShieldCheck, ShieldAlert, Smartphone, Laptop, Lock, HelpCircle } from 'lucide-react';
import { Button } from '@/components/ui/button';
import PermissionGuideDialog from '@/components/biometrics/permission-guide-dialog';
import { useVoiceDictation } from '@/components/voice/useVoiceDictation';

interface DoctorVoicePermissionBarProps {
  compact?: boolean;
}

export default function DoctorVoicePermissionBar({ compact = false }: DoctorVoicePermissionBarProps) {
  const [guideOpen, setGuideOpen] = useState(false);
  const [requesting, setRequesting] = useState(false);

  const voice = useVoiceDictation({
    onAction: () => {},
  });

  const handleRequestMic = async () => {
    setRequesting(true);
    try {
      const ok = await voice.requestMicrophonePermission();
      if (!ok) {
        setGuideOpen(true);
      }
    } finally {
      setRequesting(false);
    }
  };

  const osLabel =
    voice.osType === 'ios'
      ? 'Apple (iPhone / iPad)'
      : voice.osType === 'android'
      ? 'Android'
      : 'Desktop / Browser';

  const isGranted = voice.permissionState === 'granted';
  const isDenied = voice.permissionState === 'denied' || voice.permissionDenied;
  const isInsecure = voice.permissionState === 'insecure';

  return (
    <>
      <div
        className={`rounded-lg border p-2.5 text-xs flex flex-col gap-2 ${
          isInsecure
            ? 'bg-amber-50 border-amber-300 text-amber-950'
            : isDenied
            ? 'bg-rose-50 border-rose-300 text-rose-950'
            : isGranted
            ? 'bg-emerald-50 border-emerald-200 text-emerald-950'
            : 'bg-indigo-50/80 border-indigo-200 text-indigo-950'
        }`}
      >
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div className="flex items-center gap-2 min-w-0">
            <div
              className={`p-1.5 rounded-lg shrink-0 ${
                isInsecure
                  ? 'bg-amber-200/70 text-amber-800'
                  : isDenied
                  ? 'bg-rose-200/70 text-rose-800'
                  : isGranted
                  ? 'bg-emerald-200/70 text-emerald-800'
                  : 'bg-indigo-200/70 text-indigo-800'
              }`}
            >
              {isInsecure ? (
                <Lock className="w-3.5 h-3.5" />
              ) : isDenied ? (
                <ShieldAlert className="w-3.5 h-3.5" />
              ) : isGranted ? (
                <ShieldCheck className="w-3.5 h-3.5" />
              ) : (
                <Mic className="w-3.5 h-3.5" />
              )}
            </div>

            <div className="min-w-0">
              <div className="font-bold flex items-center gap-1.5 flex-wrap">
                <span>ระบบกรอกข้อมูลด้วยเสียง (Voice Dictation)</span>
                <span className="inline-flex items-center gap-1 px-1.5 py-0.2 rounded bg-white/80 border text-[10px] font-semibold">
                  {voice.osType === 'desktop' ? (
                    <Laptop className="w-2.5 h-2.5" />
                  ) : (
                    <Smartphone className="w-2.5 h-2.5" />
                  )}
                  {osLabel}
                </span>
              </div>
              <div className="text-[11px] opacity-85">
                {isInsecure ? (
                  <span>การขอสิทธิ์ไมค์บนมือถือ Android / Apple ต้องเปิดเว็บผ่าน HTTPS หรือ localhost</span>
                ) : isDenied ? (
                  <span>สิทธิ์ไมโครโฟนถูกปิดกั้น กรุณากดดูวิธีเปิดสิทธิ์สำหรับ {osLabel}</span>
                ) : isGranted ? (
                  <span>ไมโครโฟนพร้อมใช้งาน กดไอคอน 🎤 ในช่องกรอกข้อมูลเพื่อพูดภาษาไทยได้ทันที</span>
                ) : (
                  <span>กดขอสิทธิ์ไมโครโฟนล่วงหน้า (รองรับ Android Chrome & Apple Safari) หรือกดปุ่ม 🎤 ในแต่ละช่อง</span>
                )}
              </div>
            </div>
          </div>

          <div className="flex items-center gap-1.5 shrink-0">
            {!isGranted && !isInsecure && (
              <Button
                type="button"
                size="sm"
                disabled={requesting}
                onClick={handleRequestMic}
                className="h-7 px-2.5 text-[11px] bg-indigo-600 hover:bg-indigo-700 text-white font-semibold rounded-md shadow-2xs"
              >
                <Mic className="w-3 h-3 mr-1" />
                {requesting ? 'กำลังขอสิทธิ์...' : 'ขอสิทธิ์ไมค์ (Android / Apple)'}
              </Button>
            )}
            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={() => setGuideOpen(true)}
              className="h-7 px-2 text-[11px] bg-white/90 hover:bg-white border-slate-300 text-slate-700"
            >
              <HelpCircle className="w-3 h-3 mr-1" />
              วิธีตั้งค่า
            </Button>
          </div>
        </div>

        {!compact && (
          <div className="text-[10.5px] opacity-80 border-t border-black/10 pt-1.5 flex flex-wrap items-center gap-x-3 gap-y-0.5">
            <span>คำสั่งเสียงภาษาไทย: <strong>"วรรค"</strong></span>
            <span><strong>"ลบประโยค"</strong></span>
            <span><strong>"ยกเลิกข้อความ"</strong></span>
            <span>• แปลงตัวเลขไทยอัตโนมัติ</span>
          </div>
        )}

        {voice.error && !isGranted && (
          <div className="text-[11px] font-medium text-rose-700 bg-white/70 rounded px-2 py-1 border border-rose-200">
            {voice.error}
          </div>
        )}
      </div>

      <PermissionGuideDialog
        open={guideOpen}
        onOpenChange={setGuideOpen}
        type="microphone"
        description="เปิดสิทธิ์ไมโครโฟนบน Android หรือ Apple (iPhone / iPad) เพื่อบันทึกข้อมูลเวชระเบียนด้วยเสียง"
        onRetry={handleRequestMic}
      />
    </>
  );
}
