(function () {
	if (!window.wc || !window.wc.wcBlocksRegistry || !window.wc.wcSettings || !window.wp || !window.wp.element) {
		return;
	}

	var registerPaymentMethod = window.wc.wcBlocksRegistry.registerPaymentMethod;
	var getSetting = window.wc.wcSettings.getSetting;
	var createElement = window.wp.element.createElement;
	var decodeEntities = window.wp.htmlEntities.decodeEntities;

	var settings = getSetting('pay77_data', {});
	var label = decodeEntities(settings.title || '77 Pay');

	function Label() {
		var children = [label];
		if (settings.icon) {
			children.push(
				createElement('img', {
					src: settings.icon,
					alt: label,
					style: { height: '24px', marginLeft: 'auto' }
				})
			);
		}
		return createElement(
			'span',
			{ style: { display: 'flex', alignItems: 'center', width: '100%', gap: '8px' } },
			children
		);
	}

	function Content() {
		return createElement('div', null, decodeEntities(settings.description || ''));
	}

	registerPaymentMethod({
		name: 'pay77',
		label: createElement(Label),
		content: createElement(Content),
		edit: createElement(Content),
		ariaLabel: label,
		canMakePayment: function () {
			return true;
		},
		supports: {
			features: settings.supports || ['products']
		}
	});
})();
