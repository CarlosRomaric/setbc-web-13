
let allCheckbox = document.querySelector("#select-all-checkbox");
allCheckbox.addEventListener('change', function () {
    let checkboxes = document.querySelectorAll('input[type="checkbox"]');
    for (let i = 0; i < checkboxes.length; i++) {
        if (checkboxes[i] !== allCheckbox) {
            checkboxes[i].checked = allCheckbox.checked;
        }
    }
});
