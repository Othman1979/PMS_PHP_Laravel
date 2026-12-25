/* Keeps the department and equipment lists of a request form in step. */
(function () {
    const department = document.getElementById('department_id');
    const equipment = document.getElementById('equipment_id');
    const listed = new Set([...department.options].map(o => o.value));
    const departmentOf = option => listed.has(option?.dataset.department) ? option.dataset.department : null;

    function followEquipment() {
        department.value = departmentOf(equipment.selectedOptions[0]) ?? department.value;
    }
    function listDepartmentEquipment() {
        for (const option of equipment.options) {
            option.hidden = option.disabled = ![null, department.value].includes(departmentOf(option));
        }
        if (equipment.selectedOptions[0]?.disabled) equipment.value = '';
    }

    followEquipment();
    listDepartmentEquipment();
    department.addEventListener('change', listDepartmentEquipment);
    equipment.addEventListener('change', followEquipment);
})();
