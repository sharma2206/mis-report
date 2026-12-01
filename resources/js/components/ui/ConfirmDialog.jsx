import React from "react";
import { AlertTriangle } from "lucide-react";
import { Dialog } from "./Dialog";
import { Button } from "./Button";

export const ConfirmDialog = ({
    open = true,
    title = "Confirm action",
    description,
    confirmLabel = "Confirm",
    destructive = false,
    loading = false,
    onConfirm,
    onClose,
}) =>
    open ? (
        <Dialog title={title} onClose={onClose}>
            <div className="flex gap-3">
                <div className="flex h-9 w-9 flex-none items-center justify-center rounded-full bg-red-50 text-red-600">
                    <AlertTriangle className="h-5 w-5" />
                </div>
                <p className="text-[14px] leading-6 text-[var(--color-text-secondary)]">
                    {description}
                </p>
            </div>
            <div className="mt-6 flex justify-end gap-2">
                <Button onClick={onClose} disabled={loading}>
                    Cancel
                </Button>
                <Button
                    variant={destructive ? "danger" : "primary"}
                    loading={loading}
                    onClick={onConfirm}
                >
                    {confirmLabel}
                </Button>
            </div>
        </Dialog>
    ) : null;
