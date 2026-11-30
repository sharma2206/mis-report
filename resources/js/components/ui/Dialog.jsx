import * as DialogPrimitive from "@radix-ui/react-dialog";
import { X } from "lucide-react";

export function Dialog({ title, onClose, children }) {
    return <DialogPrimitive.Root open onOpenChange={open => !open && onClose()}>
        <DialogPrimitive.Portal>
            <DialogPrimitive.Overlay className="fixed inset-0 z-[70] bg-slate-950/50" />
            <DialogPrimitive.Content aria-describedby={undefined} className="fixed left-1/2 top-1/2 z-[71] max-h-[88dvh] w-[min(94vw,44rem)] -translate-x-1/2 -translate-y-1/2 overflow-y-auto rounded-xl bg-[var(--color-surface)] p-6 text-[var(--color-text)] shadow-xl">
                <div className="mb-5 flex items-center justify-between gap-3"><DialogPrimitive.Title className="text-lg font-semibold">{title}</DialogPrimitive.Title><DialogPrimitive.Close aria-label="Close dialog"><X size={18}/></DialogPrimitive.Close></div>
                {children}
            </DialogPrimitive.Content>
        </DialogPrimitive.Portal>
    </DialogPrimitive.Root>;
}
