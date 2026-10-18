(function () {
	'use strict';
	var manualFields = ['nav_bg', 'tab_color', 'tab_active_bg', 'heading_color', 'heading_line', 'price_color', 'btn_bg', 'btn_color'];
	document.addEventListener('input', function (event) {
		if (!event.target || manualFields.indexOf(event.target.name) === -1) {
			return;
		}
		var customTheme = document.querySelector('input[name="visual_theme"][value="custom"]');
		if (customTheme) {
			customTheme.checked = true;
		}
	});
}());
