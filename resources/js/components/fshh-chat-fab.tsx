import { useCallback, useEffect, useState } from 'react';
import { usePage } from '@inertiajs/react';
import SChatMark from '@/components/s-chat-mark';
import axios from '@/lib/axios';
import { type SharedData } from '@/types';

export default function FshhChatFab() {
    const { fshhChat, auth } = usePage<SharedData>().props;
    const [unreadCount, setUnreadCount] = useState(0);

    const fetchUnreadCount = useCallback(async () => {
        if (!fshhChat?.enabled || !auth?.user?.id) {
            return;
        }

        try {
            const response = await axios.get('/fshh-chat/unread-count');
            const total = Number(response.data?.unread_count ?? 0);
            setUnreadCount(Number.isFinite(total) && total > 0 ? total : 0);
        } catch {
            // ข้ามเงียบๆ หากดึงสถานะแชทไม่สำเร็จชั่วคราว
        }
    }, [fshhChat?.enabled, auth?.user?.id]);

    useEffect(() => {
        if (!fshhChat?.enabled || !auth?.user?.id) {
            return;
        }

        fetchUnreadCount();

        const interval = setInterval(fetchUnreadCount, 30000);
        const onFocus = () => fetchUnreadCount();
        const onVisibilityChange = () => {
            if (document.visibilityState === 'visible') {
                fetchUnreadCount();
            }
        };

        window.addEventListener('focus', onFocus);
        document.addEventListener('visibilitychange', onVisibilityChange);

        return () => {
            clearInterval(interval);
            window.removeEventListener('focus', onFocus);
            document.removeEventListener('visibilitychange', onVisibilityChange);
        };
    }, [fshhChat?.enabled, auth?.user?.id, fetchUnreadCount]);

    if (!fshhChat?.enabled || !fshhChat.openUrl) {
        return null;
    }

    return (
        <a
            href={fshhChat.openUrl}
            target="_blank"
            rel="noreferrer"
            title={unreadCount > 0 ? `เปิด S-Chat (ยังไม่ได้อ่าน ${unreadCount})` : 'เปิด S-Chat'}
            aria-label={unreadCount > 0 ? `เปิด S-Chat มี ${unreadCount} ข้อความที่ยังไม่ได้อ่าน` : 'เปิด S-Chat'}
            className="print:hidden fixed right-4 bottom-4 z-[80] flex h-14 w-14 items-center justify-center drop-shadow-[0_10px_18px_rgba(8,20,40,0.55)] transition hover:scale-105 focus:outline-none focus:ring-4 focus:ring-cyan-300/40 sm:right-6 sm:bottom-6"
        >
            <SChatMark className="h-14 w-14" />
            {unreadCount > 0 && (
                <span className="absolute -top-1 -right-1 flex h-5 min-w-[20px] items-center justify-center rounded-full bg-red-600 px-1.5 text-[11px] font-bold text-white ring-2 ring-white shadow-md animate-pulse">
                    {unreadCount > 99 ? '99+' : unreadCount}
                </span>
            )}
            <span className="sr-only">S-Chat</span>
        </a>
    );
}
