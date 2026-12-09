Mautic.companypointTriggerBindEventRows = function () {
    mQuery('#triggerEvents .trigger-event-row').off('.triggerevents').on('mouseover.triggerevents', function () {
        mQuery(this).find('.form-buttons').removeClass('hide');
    }).on('mouseout.triggerevents', function () {
        mQuery(this).find('.form-buttons').addClass('hide');
    }).on('dblclick.triggerevents', function (event) {
        event.preventDefault();
        mQuery(this).find('.btn-edit').first().click();
    });
};

Mautic.companypointTriggerOnLoad = function (container) {
    if (mQuery(container + ' #list-search').length) {
        Mautic.activateSearchAutocomplete('list-search', 'company_points.trigger');
    }

    if (mQuery('#triggerEvents').length) {
        mQuery('#triggerEvents').sortable({
            items: '.trigger-event-row',
            handle: '.reorder-handle',
            stop: function () {
                mQuery.ajax({
                    type: 'POST',
                    url: mauticAjaxUrl + '?action=plugin:leuchtfeuerAccountBasedMarketingAbm:reorderTriggerEvents',
                    data: mQuery('#triggerEvents').sortable('serialize') + '&triggerId=' + mQuery('#companypointtrigger_sessionId').val()
                });
            }
        });

        Mautic.companypointTriggerBindEventRows();
    }
};

Mautic.companypointTriggerEventOnLoad = function (container, response) {
    if (!response.eventHtml) {
        return;
    }

    const eventId = '#triggerEvent_' + response.eventId;
    if (mQuery(eventId).length) {
        mQuery(eventId).replaceWith(response.eventHtml);
    } else {
        mQuery(response.eventHtml).appendTo('#triggerEvents');
    }

    window.MauticBootstrapCompatibility?.mirrorLegacyMarkup(mQuery(eventId)[0]);

    mQuery(eventId + " a[data-toggle='ajax']").click(function (event) {
        event.preventDefault();
        return Mautic.ajaxifyLink(this, event);
    });

    mQuery(eventId + " a[data-toggle='ajaxmodal']").on('click.ajaxmodal', function (event) {
        event.preventDefault();
        Mautic.ajaxifyModal(this, event);
    });

    Mautic.companypointTriggerBindEventRows();
    mQuery('#triggerEventPlaceholder').remove();
};
