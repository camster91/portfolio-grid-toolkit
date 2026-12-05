/* global AshbiPortfolioGridSort */
(function ($) {
    'use strict';

    $(function () {
        var $list = $('#ashbpg-sort-list');
        if (!$list.length || typeof AshbiPortfolioGridSort === 'undefined') {
            return;
        }

        var $status = $('#ashbpg-sort-status');
        var saveTimer = null;
        var inFlight = false;
        var pendingSave = false;

        function setStatus(text, kind) {
            $status
                .text(text)
                .removeClass('is-saving is-saved is-error')
                .addClass(kind ? 'is-' + kind : '');
        }

        function collectOrder() {
            var ids = [];
            $list.children('li').each(function () {
                ids.push($(this).data('id'));
            });
            return ids;
        }

        // Show the menu_order values the server actually saved. The set keeps
        // its own values, so they are not simply N..1.
        function renumberMeta(orders) {
            $list.children('li').each(function () {
                var id = String($(this).data('id'));
                if (orders && Object.prototype.hasOwnProperty.call(orders, id)) {
                    $(this).find('.ashbpg-sort-meta').text('#' + orders[id]);
                }
            });
        }

        function format(template) {
            var args = Array.prototype.slice.call(arguments, 1);
            var next = 0;
            return String(template).replace(/%(?:(\d+)\$)?s/g, function (match, position) {
                var value = position ? args[Number(position) - 1] : args[next++];
                return value === undefined ? '' : String(value);
            });
        }

        var announcement = '';

        function saveOrder(message) {
            announcement = message || '';
            if (inFlight) {
                pendingSave = true;
                return;
            }

            inFlight = true;
            setStatus((announcement ? announcement + ' ' : '') + AshbiPortfolioGridSort.i18n.saving, 'saving');

            $.post(AshbiPortfolioGridSort.ajaxUrl, {
                action: 'ashbpg_save_order',
                nonce: AshbiPortfolioGridSort.nonce,
                order: collectOrder().join(','),
                post_status: AshbiPortfolioGridSort.context.postStatus,
                collection: AshbiPortfolioGridSort.context.collection,
                artist: AshbiPortfolioGridSort.context.artist
            })
                .done(function (response) {
                    if (response && response.success) {
                        if (response.data && response.data.orders) {
                            renumberMeta(response.data.orders);
                        }
                        setStatus((announcement ? announcement + ' ' : '') + AshbiPortfolioGridSort.i18n.saved, 'saved');
                        if (saveTimer) {
                            clearTimeout(saveTimer);
                        }
                        saveTimer = setTimeout(function () {
                            $status.text('').removeClass('is-saved');
                        }, 1800);
                    } else {
                        setStatus(AshbiPortfolioGridSort.i18n.error, 'error');
                    }
                })
                .fail(function () {
                    setStatus(AshbiPortfolioGridSort.i18n.error, 'error');
                })
                .always(function () {
                    inFlight = false;
                    if (pendingSave) {
                        pendingSave = false;
                        saveOrder(announcement);
                    }
                });
        }

        $list.sortable({
            handle: '.ashbpg-sort-handle',
            placeholder: 'ui-sortable-placeholder ashbpg-sort-item',
            tolerance: 'pointer',
            axis: 'y',
            opacity: 0.9,
            update: function () {
                saveOrder();
            }
        });

        // Keyboard and screen-reader users: Move up / Move down buttons do
        // what dragging does, keep focus on the moved item and announce it
        // through the #ashbpg-sort-status live region.
        $list.on('click', '.ashbpg-sort-move', function (event) {
            event.preventDefault();
            var $button = $(this);
            var direction = $button.attr('data-direction');
            var $item = $button.closest('li');
            var $target = direction === 'up' ? $item.prev('li') : $item.next('li');
            if (!$target.length) {
                return;
            }

            if (direction === 'up') {
                $item.insertBefore($target);
            } else {
                $item.insertAfter($target);
            }

            // Keep focus on a usable button of the moved item.
            var $same = $item.find('.ashbpg-sort-move[data-direction="' + direction + '"]');
            var atEdge = direction === 'up' ? !$item.prev('li').length : !$item.next('li').length;
            (atEdge ? $item.find('.ashbpg-sort-move').not($same) : $same).trigger('focus');

            var $items = $list.children('li');
            var title = $item.attr('data-title') || AshbiPortfolioGridSort.i18n.untitled;
            saveOrder(format(AshbiPortfolioGridSort.i18n.moved, title, $items.index($item) + 1, $items.length));
        });
    });
})(jQuery);
