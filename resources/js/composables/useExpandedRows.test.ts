import { effectScope, nextTick, ref } from 'vue';
import { describe, expect, it } from 'vite-plus/test';
import { useExpandedRows } from '@/composables/useExpandedRows';

describe('useExpandedRows', () => {
    it('toggles a row open and closed', () => {
        const rows = ref([{ id: 1 }, { id: 2 }]);
        const scope = effectScope();
        const expanded = scope.run(() => useExpandedRows(rows));

        if (!expanded) {
            throw new Error(
                'Expected the expanded rows composable to initialise.',
            );
        }

        expanded.toggleExpand(1);

        expect(expanded.isExpanded(1)).toBe(true);
        expect(expanded.isExpanded(2)).toBe(false);

        expanded.toggleExpand(1);

        expect(expanded.isExpanded(1)).toBe(false);
        scope.stop();
    });

    it('prunes expanded ids that leave the visible rows', async () => {
        const rows = ref([{ id: 1 }, { id: 2 }]);
        const scope = effectScope();
        const expanded = scope.run(() => useExpandedRows(rows));

        if (!expanded) {
            throw new Error(
                'Expected the expanded rows composable to initialise.',
            );
        }

        expanded.toggleExpand(1);
        expanded.toggleExpand(2);
        rows.value = [{ id: 2 }, { id: 3 }];
        await nextTick();

        expect(expanded.isExpanded(1)).toBe(false);
        expect(expanded.isExpanded(2)).toBe(true);
        scope.stop();
    });
});
