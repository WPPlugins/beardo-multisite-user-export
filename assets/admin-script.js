/**
 * Multisite User Export - Admin JavaScript
 */

/**
 * Escape a dynamic value for safe insertion into an HTML string.
 *
 * @param {*} value Raw value.
 * @return {string} HTML-escaped string.
 */
function beardoMueEscapeHtml(value) {
    if (value === null || value === undefined) {
        return '';
    }
    return String(value)
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

/**
 * Look up a localized string passed from PHP via wp_localize_script.
 *
 * @param {string} key         String key.
 * @param {string} [detail=''] Optional detail substituted for %s.
 * @return {string} Localized text, or the key when missing.
 */
function beardoMueText(key, detail) {
    const strings = (globalThis.beardoMueAjax && beardoMueAjax.strings) || {};
    const template = typeof strings[key] === 'string' ? strings[key] : key;
    return template.replace('%s', detail === undefined ? '' : String(detail));
}

function beardoMueGetIframeErrorMessage(iframe) {
    // If wp_die() happened, the response is HTML and will render into the iframe.
    const doc = iframe.contentDocument || iframe.contentWindow?.document;
    const html = doc?.documentElement?.outerHTML || '';
    const text = (doc?.body?.textContent || '').trim();

    // Heuristics: WP errors usually include wp-die-message or a full HTML page.
    const looksLikeHtml = html.includes('<html') || html.includes('<body');
    const looksLikeWpDie = html.includes('wp-die-message') || html.includes('error-page');

    if (!(looksLikeHtml || looksLikeWpDie) || text.length === 0) {
        return null;
    }

    // Prefer the wp_die message if present.
    let message = text;
    const msgEl = doc?.querySelector?.('.wp-die-message') || null;
    if (msgEl?.textContent) {
        message = msgEl.textContent.trim();
    }

    // Trim very long outputs.
    if (message.length > 400) {
        message = message.substring(0, 400) + '…';
    }

    return message;
}

jQuery(document).ready(function($) {

    function beardoMueShowNotice(type, message) {
        let $container = $('#beardo-mue-toast-container');
        if ($container.length === 0) {
            // The console class brings the stylesheet's colour tokens to the
            // toasts, which live on <body> outside the page's root.
            $container = $('<div id="beardo-mue-toast-container" class="beardo-mue-toast-container beardo-mue-console" />');
            $('body').append($container);
        }

        const noticeClass = 'notice-' + type;
        const $notice = $(
            '<div class="notice ' + noticeClass + ' is-dismissible beardo-mue-toast">' +
                '<p>' + $('<div/>').text(message).html() + '</p>' +
            '</div>'
        );

        $container.find('.beardo-mue-toast').remove();
        $container.append($notice);

        setTimeout(function() {
            $notice.fadeOut(250, function() {
                $(this).remove();
            });
        }, 6000);
    }

    function beardoMueSubmitViaIframe($form) {
        const iframeName = 'beardo-mue-download-' + Date.now();
        const $iframe = $('<iframe>', {
            name: iframeName,
            style: 'display:none; width:0; height:0; border:0;'
        });

        // Remove any old iframe
        $('iframe[name^="beardo-mue-download-"]').remove();
        $('body').append($iframe);

        const $submit = $form.find('input[type="submit"]');
        const originalLabel = $submit.val();

        $submit.prop('disabled', true).val(beardoMueText('exporting'));

        // Some browsers won't fire iframe "load" for attachment downloads.
        // Use a fallback to restore the button state.
        const fallbackTimer = setTimeout(function() {
            $submit.prop('disabled', false).val(originalLabel);
            beardoMueShowNotice('info', beardoMueText('exportNoDownload'));
            setTimeout(function() {
                $iframe.remove();
            }, 1000);
        }, 6000);

        $iframe.on('load', function() {
            // The download response (or an error page) finished streaming.
            clearTimeout(fallbackTimer);
            $submit.prop('disabled', false).val(originalLabel);

            try {
                const errorMessage = beardoMueGetIframeErrorMessage(this);
                if (errorMessage) {
                    beardoMueShowNotice('error', beardoMueText('exportFailed', errorMessage));
                } else {
                    beardoMueShowNotice('success', beardoMueText('exportFinished'));
                }
            } catch (error) {
                // If we cannot inspect the iframe (shouldn't happen in same-origin), assume success.
                // Still report for debugging.
                // eslint-disable-next-line no-console
                console.warn('Beardo MUE: unable to inspect iframe response', error);
                beardoMueShowNotice('success', beardoMueText('exportFinished'));
            }

            // Cleanup
            setTimeout(function() {
                $iframe.remove();
            }, 1000);
        });

        $form.attr('target', iframeName);

        const formEl = $form.get(0);
        // Some forms include an input named "submit" which shadows form.submit().
        if (formEl && globalThis.HTMLFormElement?.prototype && typeof globalThis.HTMLFormElement.prototype.submit === 'function') {
            globalThis.HTMLFormElement.prototype.submit.call(formEl);
        } else if (formEl && typeof formEl.submit === 'function') {
            formEl.submit();
        } else {
            beardoMueShowNotice('error', beardoMueText('exportSubmitError'));
            $submit.prop('disabled', false).val(originalLabel);
            $iframe.remove();
            return;
        }

        // Immediate feedback; completion/errors may come via iframe load.
        beardoMueShowNotice('info', beardoMueText('exportStarted'));
    }

    // ========================================
    // EXPORT BY ROLE TAB
    // ========================================

    // Select All / Deselect All for Roles (by-role tab)
    $('#beardo-mue-export-form-role').on('click', '.beardo-mue-select-all-roles', function(e) {
        e.preventDefault();
        $('#beardo-mue-export-form-role .beardo-mue-role-checkbox').prop('checked', true);
    });

    $('#beardo-mue-export-form-role').on('click', '.beardo-mue-deselect-all-roles', function(e) {
        e.preventDefault();
        $('#beardo-mue-export-form-role .beardo-mue-role-checkbox').prop('checked', false);
    });

    // ========================================
    // EXPORT BY SITE TAB
    // ========================================

    // Site selection change - Load roles via AJAX
    $('#site_id_select').on('change', function() {
        const siteId = $(this).val();

        if (!siteId) {
            // Hide roles and other fields
            $('#beardo-mue-roles-row').hide();
            $('#beardo-mue-common-fields').hide();
            $('#beardo-mue-submit-row').hide();
            return;
        }

        // Show loading
        $('#beardo-mue-roles-row').show();
        $('#beardo-mue-roles-loading').show();
        $('#beardo-mue-roles-container').hide();
        $('#beardo-mue-common-fields').hide();
        $('#beardo-mue-submit-row').hide();

        // AJAX call to get roles
        $.ajax({
            url: beardoMueAjax.ajaxUrl,
            type: 'POST',
            data: {
                action: 'beardo_mue_get_site_roles',
                site_id: siteId,
                nonce: beardoMueAjax.nonce
            },
            success: function(response) {
                if (response.success) {
                    const roles = response.data;
                    let rolesHtml = '';

                    if (roles.length === 0) {
                        rolesHtml = '<p>' + beardoMueEscapeHtml(beardoMueText('noRoles')) + '</p>';
                    } else {
                        $.each(roles, function(index, role) {
                            // Escape at the insertion point: role names are
                            // set by subsite admins and must not reach the
                            // super admin's DOM unescaped.
                            rolesHtml += '<label>';
                            rolesHtml += '<input type="checkbox" name="export_roles[]" value="' + beardoMueEscapeHtml(role.key) + '" class="beardo-mue-role-checkbox">';
                            rolesHtml += '<span>' + beardoMueEscapeHtml(role.name) + ' <span class="beardo-mue-count">(' + beardoMueEscapeHtml(role.count) + ')</span></span>';
                            rolesHtml += '</label>';
                        });
                    }

                    $('#beardo-mue-roles-list').html(rolesHtml);
                    $('#beardo-mue-roles-loading').hide();
                    $('#beardo-mue-roles-container').show();
                    $('#beardo-mue-common-fields').show();
                    $('#beardo-mue-submit-row').show();
                } else {
                    alert(beardoMueText('rolesError', response.data));
                    $('#beardo-mue-roles-row').hide();
                }
            },
            error: function() {
                alert(beardoMueText('rolesRequestError'));
                $('#beardo-mue-roles-row').hide();
            }
        });
    });

    // Select All / Deselect All for Roles (by-site tab)
    $('#beardo-mue-export-form-site').on('click', '.beardo-mue-select-all-roles', function(e) {
        e.preventDefault();
        $('#beardo-mue-export-form-site .beardo-mue-role-checkbox').prop('checked', true);
    });

    $('#beardo-mue-export-form-site').on('click', '.beardo-mue-deselect-all-roles', function(e) {
        e.preventDefault();
        $('#beardo-mue-export-form-site .beardo-mue-role-checkbox').prop('checked', false);
    });

    // ========================================
    // COMMON FUNCTIONALITY
    // ========================================

    // Select All / Deselect All for Fields (both forms)
    $('.beardo-mue-select-all-fields').on('click', function(e) {
        e.preventDefault();
        $(this).closest('form').find('.beardo-mue-field-checkbox').prop('checked', true);
    });

    $('.beardo-mue-deselect-all-fields').on('click', function(e) {
        e.preventDefault();
        $(this).closest('form').find('.beardo-mue-field-checkbox').prop('checked', false);
    });

    // Form validation + iframe submit (keeps UI responsive during file download)
    $('.beardo-mue-export-form-main').on('submit', function(e) {
        const $form = $(this);
        const rolesChecked = $form.find('.beardo-mue-role-checkbox:checked').length;
        const fieldsChecked = $form.find('.beardo-mue-field-checkbox:checked').length;

        // Check if by-site mode and site is selected
        if ($form.attr('id') === 'beardo-mue-export-form-site') {
            const siteSelected = $('#site_id_select').val();
            if (!siteSelected) {
                e.preventDefault();
                alert(beardoMueText('selectSite'));
                return false;
            }
        }

        if (rolesChecked === 0) {
            e.preventDefault();
            alert(beardoMueText('selectRole'));
            return false;
        }

        if (fieldsChecked === 0) {
            e.preventDefault();
            alert(beardoMueText('selectField'));
            return false;
        }

        e.preventDefault();
        beardoMueSubmitViaIframe($form);
    });

    // Date validation
    $('.beardo-mue-date-from, .beardo-mue-date-to').on('change', function() {
        const $form = $(this).closest('form');
        const dateFrom = $form.find('.beardo-mue-date-from').val();
        const dateTo = $form.find('.beardo-mue-date-to').val();

        if (dateFrom && dateTo) {
            const from = new Date(dateFrom);
            const to = new Date(dateTo);

            if (from > to) {
                alert(beardoMueText('dateOrder'));
                $(this).val('');
            }
        }
    });

});
