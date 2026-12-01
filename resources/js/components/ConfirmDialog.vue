<script setup lang="ts">
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { buttonVariants } from '@/components/ui/button';
import { useConfirm } from '@/composables/useConfirm';

const { state, settle } = useConfirm();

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
                <AlertDialogCancel @click="settle(false)">
                    Cancel
                </AlertDialogCancel>
                <AlertDialogAction
                    :class="
                        state.destructive
                            ? buttonVariants({ variant: 'destructive' })
                            : undefined
                    "
                    @click="settle(true)"
                >
                    {{ state.confirmText ?? 'Confirm' }}
                </AlertDialogAction>
            </AlertDialogFooter>
        </AlertDialogContent>
    </AlertDialog>
</template>
