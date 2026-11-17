/* Format absolute timestamps using the WordPress timezone shared by the restaurant. */
(function () {
  'use strict';

  var zone = window.yatoonRestaurantClockData.zone;
  var offset = /^([+-])(\d{2}):(\d{2})$/.exec(zone);
  var offsetMinutes = offset ? (Number(offset[2]) * 60 + Number(offset[3])) * (offset[1] === '-' ? -1 : 1) : 0;
  var timeOptions = {timeZone: offset ? 'UTC' : zone, hour: 'numeric', minute: '2-digit'};
  var dateTimeOptions = Object.assign({year: 'numeric', month: 'numeric', day: 'numeric'}, timeOptions);
  if (!offset) {
    timeOptions.timeZoneName = 'short';
    dateTimeOptions.timeZoneName = 'short';
  }

  var timeFormat = new Intl.DateTimeFormat(undefined, timeOptions);
  var dateTimeFormat = new Intl.DateTimeFormat(undefined, dateTimeOptions);

  window.yatoonRestaurantTime = function (timestamp, includeDate) {
    var date = new Date(timestamp + offsetMinutes * 60000);
    if (!Number.isFinite(date.getTime())) return '';
    var formatter = includeDate ? dateTimeFormat : timeFormat;
    return formatter.format(date) + (offset ? ' UTC' + zone : '');
  };
})();
