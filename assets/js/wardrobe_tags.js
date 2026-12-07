/* Searchable multi-select widgets for existing colours[] / occasions[] checkboxes.
   No external libraries or changes to the PHP form submission. */
(() => {
    'use strict';

    const pickers = [...document.querySelectorAll('.wardrobe-tag-picker')];

    function createTag(label, onRemove) {
        const tag = document.createElement('span');
        tag.className = 'wardrobe-selected-tag';

        const text = document.createElement('span');
        text.className = 'wardrobe-selected-tag-text';
        text.textContent = label;

        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'wardrobe-selected-remove';
        remove.textContent = '×';
        remove.setAttribute('aria-label', `Remove ${label}`);
        remove.addEventListener('click', onRemove);

        tag.append(text, remove);
        return tag;
    }

    for (const picker of pickers) {
        const fieldset = picker.closest('.wardrobe-tag-group');
        const selectedArea = fieldset.querySelector('.wardrobe-tag-selected');
        const summaryText = picker.querySelector('.wardrobe-tag-summary-text');
        const search = picker.querySelector('.wardrobe-tag-search');
        const noResults = picker.querySelector('.wardrobe-tag-no-results');
        const choices = [...picker.querySelectorAll('.wardrobe-tag-choice')];
        const customInput = fieldset.querySelector('.wardrobe-custom-colour');

        function currentCustomValues() {
            return customInput
                ? customInput.value.split(',').map(s => s.trim()).filter(Boolean)
                : [];
        }

        function renderTags() {
            selectedArea.replaceChildren();
            let count = 0;

            for (const choice of choices) {
                const checkbox = choice.querySelector('input[type="checkbox"]');
                if (!checkbox.checked) continue;
                count += 1;
                selectedArea.append(createTag(checkbox.value, () => {
                    checkbox.checked = false;
                    renderTags();
                }));
            }

            for (const [i, colour] of currentCustomValues().entries()) {
                count += 1;
                selectedArea.append(createTag(colour, () => {
                    if (!customInput) return;
                    const shades = currentCustomValues();
                    shades.splice(i, 1);
                    customInput.value = shades.join(', ');
                    renderTags();
                }));
            }

            summaryText.textContent = count === 0
                ? picker.dataset.placeholder
                : `Add more (${count} selected)`;
        }

        function filterOptions() {
            const query = search.value.trim().toLocaleLowerCase();
            let found = 0;

            for (const choice of choices) {
                const name = choice.querySelector('input[type="checkbox"]').value;
                const matches = name.toLocaleLowerCase().includes(query);
                choice.hidden = !matches;
                if (matches) found += 1;
            }

            noResults.hidden = found > 0;
        }

        choices.forEach(choice => {
            choice.querySelector('input[type="checkbox"]')
                .addEventListener('change', renderTags);
        });

        if (customInput) {
            customInput.addEventListener('input', renderTags);
        }

        search.addEventListener('input', filterOptions);
        search.addEventListener('keydown', event => {
            if (event.key !== 'Enter') return;
            event.preventDefault(); // Prevent accidentally submitting Add/Edit Clothing.
            const first = choices.find(choice => !choice.hidden);
            if (first) {
                const checkbox = first.querySelector('input[type="checkbox"]');
                checkbox.checked = !checkbox.checked;
                renderTags();
            }
        });

        picker.addEventListener('toggle', () => {
            if (picker.open) {
                for (const other of pickers) {
                    if (other !== picker) other.open = false;
                }
                search.focus();
            } else {
                search.value = '';
                filterOptions();
            }
        });

        picker.addEventListener('keydown', event => {
            if (event.key === 'Escape' && picker.open) {
                picker.open = false;
                picker.querySelector('summary').focus();
            }
        });

        renderTags();
    }

    document.addEventListener('pointerdown', event => {
        for (const picker of pickers) {
            if (picker.open && !picker.contains(event.target)) {
                picker.open = false;
            }
        }
    });
})();
