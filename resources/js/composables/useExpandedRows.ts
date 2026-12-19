import { ref, watch, type Ref } from 'vue';

/**
 * Expanded detail rows for a log table. Ids are pruned whenever the
 * visible rows change, so a row never reappears expanded after the
 * filter, sort, or page that produced a new result set.
 */
export function useExpandedRows(rows: Ref<readonly { id: number }[]>) {
    const expandedIds = ref<number[]>([]);

    watch(rows, (currentRows) => {
        const visibleIds = new Set(currentRows.map((row) => row.id));

        expandedIds.value = expandedIds.value.filter((id) =>
            visibleIds.has(id),
        );
    });

    function toggleExpand(id: number): void {
        expandedIds.value = expandedIds.value.includes(id)
            ? expandedIds.value.filter((expandedId) => expandedId !== id)
            : [...expandedIds.value, id];
    }

    function isExpanded(id: number): boolean {
        return expandedIds.value.includes(id);
    }

    return { expandedIds, toggleExpand, isExpanded };
}
