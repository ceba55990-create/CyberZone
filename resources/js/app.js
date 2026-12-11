import './bootstrap';
import Alpine from 'alpinejs';
import $ from 'jquery';
import select2 from 'select2';
import dualListbox from 'bootstrap4-duallistbox';
import 'select2/dist/css/select2.css';
import 'bootstrap4-duallistbox/dist/bootstrap-duallistbox.css';
import '../css/blog-filters.css';
import '../css/blog-tags.css';

window.$ = window.jQuery = $;
select2(window, $);
dualListbox(window, $);

window.Alpine = Alpine;
Alpine.start();

$(function () {
    $('select[data-blog-filters]').select2({
        width: '100%',
        placeholder: 'Оберіть мітки',
        closeOnSelect: false,
        dropdownCssClass: 'blog-filter-dropdown',
        language: {
            noResults: () => 'Міток не знайдено',
            searching: () => 'Пошук…',
        },
    });

    $('select[data-blog-duallist]').each(function () {
        const select = $(this);
        select.bootstrapDualListbox({
            nonSelectedListLabel: 'Доступні мітки',
            selectedListLabel: 'Вибрані мітки',
            moveOnSelect: false,
            moveOnDoubleClick: false,
            helperSelectNamePostfix: false,
            selectorMinimalHeight: 240,
            filterPlaceHolder: 'Пошук міток',
            filterTextClear: 'Показати всі',
            moveSelectedLabel: 'Додати вибрані мітки',
            moveAllLabel: 'Додати всі мітки',
            removeSelectedLabel: 'Прибрати вибрані мітки',
            removeAllLabel: 'Прибрати всі мітки',
            btnMoveText: 'Додати →',
            btnMoveAllText: 'Додати всі ⇉',
            btnRemoveText: '← Прибрати',
            btnRemoveAllText: '⇇ Прибрати всі',
            infoText: 'Усього: {0}',
            infoTextFiltered: 'Знайдено: {0} із {1}',
            infoTextEmpty: 'Список порожній',
        });

        const container = select.bootstrapDualListbox('getContainer');
        // The plugin listens to keyup/change; include pasted and autofilled searches.
        container.find('.filter').on('input', function () {
            $(this).trigger('change');
        });
        container.find('.box1 select').attr('aria-label', 'Доступні мітки');
        container.find('.box2 select').attr('aria-label', 'Вибрані мітки');
        container.find('.box1 .filter').attr('aria-label', 'Пошук доступних міток');
        container.find('.box2 .filter').attr('aria-label', 'Пошук вибраних міток');
        container.find('select').attr({
            'aria-describedby': select.attr('aria-describedby'),
            'aria-invalid': select.attr('aria-invalid'),
        });
    });
});
