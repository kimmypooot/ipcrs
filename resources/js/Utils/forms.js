// How a form's template columns map onto what is shown and what can be typed.

const includes = (field, entry) => String(field.entry_type ?? '').replace(/_/g, ' ').toLowerCase().includes(entry);

/** Whether a column belongs to the targets, the accomplishments, or (no entry type) both. */
export const isTargetColumn = (field) => !field.entry_type || includes(field, 'target');
export const isAccomplishmentColumn = (field) => !field.entry_type || includes(field, 'accomplishment');

/** The columns shown in a mode: targets show target columns; accomplishments show everything. */
export const columnsFor = (fields, mode) => (mode === 'target' ? fields.filter(isTargetColumn) : fields);

/** Whether the person can type in this column in this mode. */
export const editableIn = (field, mode) => (mode === 'target' ? isTargetColumn(field) : isAccomplishmentColumn(field));

export const rowIsLocked = (row) => row.__locked_from_parent === true || row.__locked_from_dpcr === true || row.__locked_from_opcr === true;

/** A cell as text, for the read-only view. */
export const cellText = (field, row) => {
    const value = row?.[field.field_key];

    if (field.data_type === 'field_group') {
        const parts = (field.sub_fields ?? [])
            .filter((sub) => sub.active !== false)
            .map((sub) => [sub.label, value?.[sub.field_key]])
            .filter(([, v]) => v !== null && v !== undefined && v !== '');

        return parts.map(([label, v]) => `${label}: ${v}`).join('  ');
    }

    if (Array.isArray(value)) return value.join(', ');

    return value === null || value === undefined ? '' : String(value);
};

export const emptyRow = (fields) => {
    const row = {};

    fields.forEach((field) => {
        row[field.field_key] = field.data_type === 'field_group' ? Object.fromEntries((field.sub_fields ?? []).map((sub) => [sub.field_key, null])) : '';
    });

    return row;
};
