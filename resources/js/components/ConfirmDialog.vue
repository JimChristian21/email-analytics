<script setup lang="ts">
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { useConfirm } from '@/composables/useConfirm';

const { state, settle } = useConfirm();

// Escape, an outside click or Cancel close the dialog: treat as "no".
function onOpenChange(open: boolean): void {
    if (!open) {
        settle(false);
    }
}
</script>

<template>
    <AlertDialog :open="state.open" @update:open="onOpenChange">
        <AlertDialogContent>
            <AlertDialogHeader>
                <AlertDialogTitle>{{ state.title }}</AlertDialogTitle>
                <AlertDialogDescription v-if="state.description">
                    {{ state.description }}
                </AlertDialogDescription>
            </AlertDialogHeader>
            <AlertDialogFooter>
                <AlertDialogCancel>Cancel</AlertDialogCancel>
                <!--
                    A plain Button, not AlertDialogAction: the action closes the
                    dialog first (firing update:open -> settle(false)), which
                    resolved every confirmation as cancelled.
                -->
                <Button
                    type="button"
                    :variant="state.destructive ? 'destructive' : 'default'"
                    @click="settle(true)"
                >
                    {{ state.confirmText ?? 'Confirm' }}
                </Button>
            </AlertDialogFooter>
        </AlertDialogContent>
    </AlertDialog>
</template>
