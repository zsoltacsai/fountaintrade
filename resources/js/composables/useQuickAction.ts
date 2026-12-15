import { computed } from 'vue';
import { usePermissions } from '@/composables/usePermissions';
import { index as posIndex } from '@/routes/pos';

export function useQuickAction() {
    const { can } = usePermissions();

    const newSale = computed(() => (can('pos.sales.sell') ? posIndex() : null));

    return { newSale };
}
