<script>
    (() => {
        const department = document.getElementById('department_id');
        const equipment = document.getElementById('equipment_id');
        if (!department || !equipment) return;
        const listed = new Set([...department.options].map(o => o.value));
        const ownDepartment = option => option.dataset.department && listed.has(option.dataset.department) ? option.dataset.department : null;
        const preselected = equipment.selectedOptions[0];
        if (preselected && ownDepartment(preselected)) department.value = ownDepartment(preselected);
        const filter = () => {
            for (const option of equipment.options) {
                const hidden = ownDepartment(option) !== null && ownDepartment(option) !== department.value;
                option.hidden = hidden;
                option.disabled = hidden;
            }
            const chosen = equipment.selectedOptions[0];
            if (chosen && chosen.disabled) equipment.value = '';
        };
        department.addEventListener('change', filter);
        equipment.addEventListener('change', () => {
            const chosen = equipment.selectedOptions[0];
            if (chosen && ownDepartment(chosen)) department.value = ownDepartment(chosen);
        });
        filter();
    })();
</script>
