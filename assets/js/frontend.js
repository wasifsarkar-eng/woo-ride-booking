(function () {
	const root = document.querySelector("[data-wrb-booking]");
	if (!root || !window.wrbBooking) {
		return;
	}

	const state = {
		step: 1,
		serviceId: null,
		serviceTitle: "",
		quoteId: "",
		quote: null,
		selectedVehicleId: null,
		selectedVehicle: null,
		googleReady: false,
	};

	const progressItems = Array.from(root.querySelectorAll(".wrb-booking__progress span"));
	const steps = Array.from(root.querySelectorAll(".wrb-step"));
	const summaryCard = root.querySelector("[data-summary-card]");
	const summaryContent = root.querySelector("[data-summary-content]");
	const summaryToggle = root.querySelector("[data-summary-toggle]");
	const feedback = root.querySelector("[data-feedback]");
	const routeSummary = root.querySelector("[data-route-summary]");
	const vehicleResults = root.querySelector("[data-vehicle-results]");
	const reviewPanel = root.querySelector("[data-review-panel]");
	const reviewTitle = root.querySelector("[data-review-title]");
	const routeMap = root.querySelector("[data-route-map]");
	const mapPlaceholder = root.querySelector("[data-map-placeholder]");
	const routeFrom = root.querySelector("[data-route-from]");
	const routeTo = root.querySelector("[data-route-to]");
	const routeDistance = root.querySelector("[data-route-distance]");
	const routeDuration = root.querySelector("[data-route-duration]");
	const airportFieldGroups = Array.from(root.querySelectorAll("[data-airport-field]"));
	const childSeatCountGroup = root.querySelector("[data-child-seat-count]");
	const tipCustomGroup = root.querySelector("[data-tip-custom]");
	const returnTripToggleGroup = root.querySelector("[data-return-trip-toggle]");
	const returnTripFieldGroups = Array.from(root.querySelectorAll("[data-return-trip-field]"));
	const addToCartForm = root.querySelector("[data-add-to-cart-form]");
	const addToCartQuote = root.querySelector("[data-add-to-cart-quote]");
	const addToCartVehicle = root.querySelector("[data-add-to-cart-vehicle]");
	const addBookingButton = root.querySelector("[data-add-booking]");
	const quoteRequestPanel = root.querySelector("[data-quote-request-panel]");
	const quoteRequestCopy = root.querySelector("[data-quote-request-copy]");
	const quoteSubmitButton = root.querySelector("[data-quote-submit]");
	const quoteServiceId = root.querySelector("[data-quote-service-id]");
	const quoteVehicleId = root.querySelector("[data-quote-vehicle-id]");
	const quotePickupAddress = root.querySelector("[data-quote-pickup-address]");
	const quoteDropoffAddress = root.querySelector("[data-quote-dropoff-address]");
	const quotePickupCountry = root.querySelector("[data-quote-pickup-country]");
	const quoteDropoffCountry = root.querySelector("[data-quote-dropoff-country]");
	const quotePickupDate = root.querySelector("[data-quote-pickup-date]");
	const quotePickupTime = root.querySelector("[data-quote-pickup-time]");
	const quoteRouteDistance = root.querySelector("[data-quote-route-distance]");
	const quoteChildSeat = root.querySelector("[data-quote-child-seat]");
	const quoteChildSeatCount = root.querySelector("[data-quote-child-seat-count]");
	const quoteTipOption = root.querySelector("[data-quote-tip-option]");
	const quoteTipPercentage = root.querySelector("[data-quote-tip-percentage]");
	const quoteTipAmount = root.querySelector("[data-quote-tip-amount]");
	const quotePassengers = root.querySelector("[data-quote-passengers]");
	const quoteLuggage = root.querySelector("[data-quote-luggage]");
	const serviceNextButton = root.querySelector('[data-step="1"] [data-next-step]');
	const vehicleNextButton = root.querySelector('[data-step="3"] [data-next-step]');

	const fields = {};
	root.querySelectorAll("[data-field]").forEach((field) => {
		fields[field.dataset.field] = field;
	});

	const serviceCards = Array.from(root.querySelectorAll("[data-service-card]"));
	const pickerFields = Array.from(root.querySelectorAll("[data-picker-field]"));
	const pickerInputs = Array.from(root.querySelectorAll('input[type="date"], input[type="time"]'));

	let map;
	let routePolyline;
	let decodePath;
	let autocompleteInitialized = false;

	const escapeHtml = (value) => String(value ?? "")
		.replaceAll("&", "&amp;")
		.replaceAll("<", "&lt;")
		.replaceAll(">", "&gt;")
		.replaceAll('"', "&quot;")
		.replaceAll("'", "&#39;");

	const formatMoney = (value) => `${window.wrbBooking.currency}${Number(value || 0).toFixed(2)}`;
	const isUrgentService = () => {
		const selectedCard = getSelectedServiceCard();
		return !!(selectedCard && selectedCard.dataset.urgentBookingService === "1");
	};
	const isEnquiryService = () => getSelectedServiceCard()?.dataset.customEnquiryOnly === "1";
	const isQuoteOnlyVehicle = (entry) => isUrgentService() || isEnquiryService() || !!(entry && entry.vehicle && entry.vehicle.quote_only);
	// Showing an estimate must not enable checkout for approval-only rides.
	const shouldShowVehiclePricing = (entry) => {
		if (!entry || !entry.vehicle || !entry.pricing) {
			return false;
		}
		return isUrgentService()
			? getSelectedServiceCard().dataset.urgentShowPricing === "1"
			: (isEnquiryService() ? getSelectedServiceCard().dataset.enquiryShowPricing === "1" : !isQuoteOnlyVehicle(entry));
	};
	const surchargeLabels = {
		gratuity: "Gratuity",
		night_fee: "Over-Night Fee",
		tip: "Tip",
	};

	const getTodayDate = () => {
		const today = new Date();
		const offset = today.getTimezoneOffset();
		const localDate = new Date(today.getTime() - (offset * 60 * 1000));
		return localDate.toISOString().slice(0, 10);
	};

	const updateStep = (step) => {
		state.step = step;
		steps.forEach((panel) => panel.classList.toggle("is-active", Number(panel.dataset.step) === step));
		progressItems.forEach((item, index) => item.classList.toggle("is-active", index + 1 <= step));
		syncSummaryCardVisibility();
	};

	const setFeedback = (message, isError = false) => {
		if (!feedback) {
			return;
		}

		feedback.textContent = message || "";
		feedback.classList.toggle("is-error", isError);
	};

	const syncSummaryVisibility = (hasBreakdown = false) => {
		if (!summaryContent || !summaryToggle) {
			return;
		}

		summaryToggle.hidden = !hasBreakdown;
		if (!hasBreakdown) {
			summaryToggle.textContent = "Show Price Breakdown";
			summaryContent.hidden = false;
			return;
		}

		summaryToggle.textContent = summaryContent.hidden ? "Show Price Breakdown" : "Hide Price Breakdown";
	};

	const syncSummaryCardVisibility = () => {
		if (!summaryCard) {
			return;
		}

		summaryCard.hidden = state.step !== 4;
	};

	const clearLocationSelection = (prefix) => {
		["place_id", "country", "lat", "lng"].forEach((suffix) => {
			const field = fields[`${prefix}_${suffix}`];
			if (field) {
				field.value = "";
			}
		});
	};

	const getCountryCodeFromPlace = (place) => {
		if (!place || !Array.isArray(place.addressComponents)) {
			return "";
		}

		const countryComponent = place.addressComponents.find((component) => Array.isArray(component.types) && component.types.includes("country"));
		return countryComponent && countryComponent.shortText ? String(countryComponent.shortText).toUpperCase() : "";
	};

	const updateRouteMeta = (quote = null) => {
		const route = quote && quote.route ? quote.route : null;

		if (routeFrom) {
			routeFrom.textContent = fields.pickup_address.value || "Select a pickup location";
		}
		if (routeTo) {
			routeTo.textContent = fields.dropoff_address.value || "Select a drop-off location";
		}
		if (routeDistance) {
			routeDistance.textContent = route ? `${route.distance_miles} miles` : "Waiting for route calculation";
		}
		if (routeDuration) {
			routeDuration.textContent = route ? route.duration_text : "Waiting for route calculation";
		}
	};

	const getPayload = () => {
		const payload = {};
		Object.entries(fields).forEach(([key, field]) => {
			payload[key] = field.type === "checkbox" ? field.checked : field.value.trim();
		});
		payload.service_id = state.serviceId;
		return payload;
	};

	const getTipSummaryLabel = () => {
		const tipOption = fields.tip_option ? fields.tip_option.value : "none";
		if (tipOption === "custom") {
			const amount = Number(fields.tip_amount ? fields.tip_amount.value : 0);
			return amount > 0 ? formatMoney(amount) : "Custom";
		}

		if (tipOption === "none") {
			return "None";
		}

		return `${tipOption}%`;
	};

	const openNativePicker = (input) => {
		if (!input || input.disabled) {
			return;
		}

		input.focus();
		if (typeof input.showPicker === "function") {
			try {
				input.showPicker();
			} catch (error) {
				// Ignore browsers that block programmatic picker opening outside supported flows.
			}
		}
	};

	const blockManualPickerEntry = (event) => {
		const allowedKeys = ["Tab", "Shift", "Escape"];
		if (allowedKeys.includes(event.key)) {
			return;
		}

		if (event.key === "Enter" || event.key === " ") {
			event.preventDefault();
			openNativePicker(event.currentTarget);
			return;
		}

		event.preventDefault();
	};

	const supportsProgrammaticPicker = (input) => !!(input && typeof input.showPicker === "function");

	const syncDateConstraints = () => {
		if (fields.pickup_date) {
			fields.pickup_date.min = getTodayDate();
		}

		if (fields.return_date) {
			fields.return_date.min = fields.pickup_date.value || getTodayDate();
			if (fields.return_date.value && fields.pickup_date.value && fields.return_date.value < fields.pickup_date.value) {
				fields.return_date.value = fields.pickup_date.value;
			}
		}
	};

	const syncChildSeatFields = () => {
		const enabled = !!(fields.child_seat && fields.child_seat.checked);
		if (childSeatCountGroup) {
			childSeatCountGroup.hidden = !enabled;
		}

		if (fields.child_seat_count) {
			fields.child_seat_count.disabled = !enabled;
			if (!enabled) {
				fields.child_seat_count.value = "0";
			} else if (!fields.child_seat_count.value || Number(fields.child_seat_count.value) < 1) {
				fields.child_seat_count.value = "1";
			}
		}
	};

	const syncTipFields = () => {
		const tipOption = fields.tip_option ? fields.tip_option.value : "none";
		const isCustom = tipOption === "custom";

		if (tipCustomGroup) {
			tipCustomGroup.hidden = !isCustom;
		}

		if (fields.tip_amount) {
			fields.tip_amount.disabled = !isCustom;
			if (!isCustom) {
				fields.tip_amount.value = "0";
			}
		}

		if (fields.tip_percentage) {
			fields.tip_percentage.value = !isCustom && tipOption !== "none" ? tipOption : "0";
		}
	};

	const hasQuoteInputs = () => !!(
		state.serviceId
		&& fields.pickup_date && fields.pickup_date.value
		&& fields.pickup_time && fields.pickup_time.value
		&& fields.pickup_place_id && fields.pickup_place_id.value
		&& fields.dropoff_place_id && fields.dropoff_place_id.value
		&& fields.pickup_lat && fields.pickup_lat.value
		&& fields.pickup_lng && fields.pickup_lng.value
		&& fields.dropoff_lat && fields.dropoff_lat.value
		&& fields.dropoff_lng && fields.dropoff_lng.value
	);

	const getSelectedServiceCard = () => {
		if (state.serviceId) {
			return serviceCards.find((card) => Number(card.dataset.serviceId) === Number(state.serviceId)) || null;
		}

		return root.querySelector("[data-service-card].is-selected");
	};

	const syncReturnTripFields = () => {
		const selectedCard = getSelectedServiceCard();
		const returnTripEnabled = selectedCard ? selectedCard.dataset.returnTripEnabled === "1" : false;
		const showReturnFields = returnTripEnabled && !!(fields.return_trip && fields.return_trip.checked);

		if (returnTripToggleGroup) {
			returnTripToggleGroup.hidden = !returnTripEnabled;
		}

		if (fields.return_trip) {
			fields.return_trip.disabled = !returnTripEnabled;
		}

		if (!returnTripEnabled && fields.return_trip) {
			fields.return_trip.checked = false;
		}

		returnTripFieldGroups.forEach((group) => {
			group.hidden = !showReturnFields;
			group.querySelectorAll("input, select, textarea").forEach((field) => {
				field.disabled = !showReturnFields;
			});
		});

		if (!showReturnFields) {
			["return_date", "return_time"].forEach((fieldKey) => {
				if (fields[fieldKey]) {
					fields[fieldKey].value = "";
				}
			});
		}

		syncDateConstraints();
	};

	const syncServiceDependentFields = () => {
		const selectedCard = getSelectedServiceCard();
		const airportFieldsEnabled = selectedCard ? selectedCard.dataset.airportFieldsEnabled === "1" : false;

		airportFieldGroups.forEach((group) => {
			group.hidden = !airportFieldsEnabled;
			group.querySelectorAll("input, select, textarea").forEach((field) => {
				field.disabled = !airportFieldsEnabled;
			});
		});

		if (!airportFieldsEnabled) {
			["airport_related", "flight_number", "airline"].forEach((fieldKey) => {
				if (!fields[fieldKey]) {
					return;
				}

				if (fields[fieldKey].type === "checkbox") {
					fields[fieldKey].checked = false;
				} else {
					fields[fieldKey].value = "";
				}
			});
		}

		syncReturnTripFields();
	};

	const syncQuoteRequestPanel = () => {
		if (!quoteRequestPanel) {
			return;
		}

		const isQuoteOnly = isQuoteOnlyVehicle(state.selectedVehicle);
		quoteRequestPanel.hidden = !isQuoteOnly;
		reviewPanel.hidden = isQuoteOnly && !shouldShowVehiclePricing(state.selectedVehicle);

		if (vehicleNextButton) {
			vehicleNextButton.disabled = !state.selectedVehicle;
		}

		if (reviewTitle) {
			reviewTitle.textContent = isUrgentService() ? "Submit for Approval" : (isEnquiryService() ? "Send an Enquiry" : (isQuoteOnly ? "Request a Custom Quote" : "Review and Continue to Checkout"));
		}

		if (addBookingButton) {
			addBookingButton.hidden = isQuoteOnly;
		}

		if (!isQuoteOnly || !state.selectedVehicle || !state.quote) {
			return;
		}

		if (quoteRequestCopy) {
			quoteRequestCopy.textContent = isUrgentService()
				? "This urgent booking request is only available for pickups within 12 hours. Submit your details below for approval."
				: `${isEnquiryService() ? state.serviceTitle : state.selectedVehicle.vehicle.name} requires a manual quote. Submit your trip details below and we will contact you with final pricing.`;
		}
		if (quoteSubmitButton) {
			quoteSubmitButton.textContent = isUrgentService() ? "Submit for Approval" : (isEnquiryService() ? "Send Enquiry" : "Send Quote Request");
		}
		if (quoteServiceId) {
			quoteServiceId.value = String(state.serviceId || "");
		}
		if (quoteVehicleId) {
			quoteVehicleId.value = String(state.selectedVehicle.vehicle.id || "");
		}
		if (quotePickupAddress) {
			quotePickupAddress.value = fields.pickup_address.value || "";
		}
		if (quoteDropoffAddress) {
			quoteDropoffAddress.value = fields.dropoff_address.value || "";
		}
		if (quotePickupCountry) {
			for (const prefix of ["pickup", "dropoff"]) {
				const input = root.querySelector(`[data-quote-${prefix}-place-id]`);
				if (input) input.value = fields[`${prefix}_place_id`].value || "";
			}
			quotePickupCountry.value = fields.pickup_country.value || "";
		}
		if (quoteDropoffCountry) {
			quoteDropoffCountry.value = fields.dropoff_country.value || "";
		}
		if (quotePickupDate) {
			quotePickupDate.value = fields.pickup_date.value || "";
		}
		if (quotePickupTime) {
			quotePickupTime.value = fields.pickup_time.value || "";
		}
		if (quoteRouteDistance) {
			quoteRouteDistance.value = state.quote.route ? `${state.quote.route.distance_miles} miles` : "";
		}
		if (quoteChildSeat) {
			quoteChildSeat.value = fields.child_seat && fields.child_seat.checked ? "1" : "0";
		}
		if (quoteChildSeatCount) {
			quoteChildSeatCount.value = fields.child_seat && fields.child_seat.checked ? (fields.child_seat_count.value || "1") : "0";
		}
		if (quoteTipOption) {
			quoteTipOption.value = fields.tip_option ? fields.tip_option.value : "none";
		}
		if (quoteTipPercentage) {
			quoteTipPercentage.value = fields.tip_percentage ? fields.tip_percentage.value : "0";
		}
		if (quoteTipAmount) {
			quoteTipAmount.value = fields.tip_amount ? fields.tip_amount.value : "0";
		}
		if (quotePassengers) {
			quotePassengers.value = fields.passengers.value || "1";
		}
		if (quoteLuggage) {
			quoteLuggage.value = fields.luggage.value || "0";
		}
	};

	const renderSummary = () => {
		if (!state.quote || !state.selectedVehicle) {
			summaryContent.innerHTML = "<p>Select a service and calculate the route to see your live fare.</p>";
			if (summaryContent) {
				summaryContent.hidden = false;
			}
			syncSummaryVisibility(false);
			return;
		}

		const pricing = state.selectedVehicle.pricing;
		if (!shouldShowVehiclePricing(state.selectedVehicle)) {
			summaryContent.innerHTML = isUrgentService()
				? "<p>This urgent booking service is submitted for approval only. Price breakdown will be shared after review.</p>"
				: "<p>This booking requires a custom quotation. Price breakdown will be shared after review.</p>";
			if (summaryContent) {
				summaryContent.hidden = false;
			}
			syncSummaryVisibility(false);
			return;
		}

		const priceLabel = pricing.pricing_mode === "flat" ? "Flat Fare" : "Base Fare";
		const subtotalBeforeSurcharges = Number(pricing.subtotal_before_surcharges || 0);
		const surcharges = Object.entries(pricing.surcharges)
			.filter(([, item]) => Number(item.amount) > 0)
			.map(([key, item]) => {
				const label = surchargeLabels[key] || key.replace(/_/g, " ");
				return `<li class="b-sum b-sum--${escapeHtml(key.replace(/_/g, "-"))}">${escapeHtml(label)}: ${formatMoney(item.amount)}</li>`;
			})
			.join("");

		summaryContent.innerHTML = `
			<p><strong>Service:</strong> ${escapeHtml(state.serviceTitle)}</p>
			<p><strong>Vehicle:</strong> ${escapeHtml(state.selectedVehicle.vehicle.name)}</p>
			<p><strong>Route:</strong> ${escapeHtml(state.quote.route.distance_miles)} miles, ${escapeHtml(state.quote.route.duration_text)}</p>
			<ul>
				<li class="b-sum b-sum--base-fare">${priceLabel}: ${formatMoney(pricing.base_fare)}</li>
				<li class="b-sum b-sum--per-mile-rate">Per Mile Rate: ${formatMoney(pricing.per_mile_rate)}</li>
				<li class="b-sum b-sum--distance-charge">Distance Charge: ${formatMoney(pricing.distance_charge)}</li>
				<li class="b-sum b-sum--subtotal">Subtotal: ${formatMoney(subtotalBeforeSurcharges)}</li>
				${surcharges}
			</ul>
			<p class="wrb-summary-total"><strong>${isQuoteOnlyVehicle(state.selectedVehicle) ? "Estimated Fare" : "Total"}:</strong> ${formatMoney(pricing.final_fare)}</p>
		`;
		if (summaryContent) {
			summaryContent.hidden = true;
		}
		syncSummaryVisibility(true);
	};

	const renderVehicles = () => {
		if (!state.quote) {
			return;
		}

		if (!state.quote.vehicles.length) {
			vehicleResults.innerHTML = "<p>No vehicles are available for the selected service and schedule.</p>";
			return;
		}

		vehicleResults.innerHTML = state.quote.vehicles.map((entry) => {
			const quoteOnly = isQuoteOnlyVehicle(entry);
			const availabilityLabel = shouldShowVehiclePricing(entry)
				? `${quoteOnly ? "Estimated Fare: " : ""}${formatMoney(entry.pricing.final_fare)}`
				: (isEnquiryService() && !isUrgentService() ? "Send an Enquiry" : "Submit for Approval");
			const quoteBadge = quoteOnly ? `<p class="wrb-vehicle-card__badge">${isUrgentService() ? "Approval Required" : (isEnquiryService() ? "Enquiry Required" : "Custom Quote Required")}</p>` : "";

			return `
				<button type="button" class="wrb-vehicle-card" data-vehicle-id="${entry.vehicle.id}">
					<img src="${escapeHtml(entry.vehicle.image)}" alt="" />
					<div>
						<strong>${escapeHtml(entry.vehicle.name)}</strong>
						<p>${escapeHtml(entry.vehicle.description || "")}</p>
						<p>${escapeHtml(entry.vehicle.passenger_capacity)} passengers | ${escapeHtml(entry.vehicle.luggage_capacity)} luggage</p>
						${quoteBadge}
					</div>
					<span>${availabilityLabel}</span>
				</button>
			`;
		}).join("");

		vehicleResults.querySelectorAll("[data-vehicle-id]").forEach((button) => {
			button.addEventListener("click", () => {
				state.selectedVehicleId = Number(button.dataset.vehicleId);
				state.selectedVehicle = state.quote.vehicles.find((entry) => Number(entry.vehicle.id) === state.selectedVehicleId) || null;
				vehicleResults.querySelectorAll("[data-vehicle-id]").forEach((item) => item.classList.remove("is-selected"));
				button.classList.add("is-selected");
				syncQuoteRequestPanel();
				renderSummary();
				renderReview();
				updateStep(4);
				setFeedback("");
			});
		});
	};

	const renderReview = () => {
		if (!state.selectedVehicle || !state.quote) {
			reviewPanel.innerHTML = "<p>Select a vehicle to continue.</p>";
			reviewPanel.hidden = false;
			return;
		}

		if (!shouldShowVehiclePricing(state.selectedVehicle)) {
			reviewPanel.innerHTML = "";
			reviewPanel.hidden = true;
			return;
		}

		reviewPanel.hidden = false;
		reviewPanel.innerHTML = `
			<div class="wrb-review-card">
				<p><strong>Service:</strong> ${escapeHtml(state.serviceTitle)}</p>
				<p><strong>Pickup:</strong> ${escapeHtml(fields.pickup_address.value)}</p>
				<p><strong>Drop-off:</strong> ${escapeHtml(fields.dropoff_address.value)}</p>
				<p><strong>Distance:</strong> ${escapeHtml(state.quote.route.distance_miles)} miles</p>
				<p><strong>Pickup Time:</strong> ${escapeHtml(fields.pickup_date.value)} ${escapeHtml(fields.pickup_time.value)}</p>
				<p><strong>Tip:</strong> ${escapeHtml(getTipSummaryLabel())}</p>
				${fields.child_seat && fields.child_seat.checked ? `<p><strong>Child Seats:</strong> ${escapeHtml(fields.child_seat_count.value || "1")}</p>` : ""}
				<p><strong>Vehicle:</strong> ${escapeHtml(state.selectedVehicle.vehicle.name)}</p>
				<p><strong>${isQuoteOnlyVehicle(state.selectedVehicle) ? "Estimated Fare" : "Final Fare"}:</strong> ${formatMoney(state.selectedVehicle.pricing.final_fare)}</p>
				${isQuoteOnlyVehicle(state.selectedVehicle) ? "<p>This fare is an estimate and is subject to approval.</p>" : ""}
			</div>
		`;
	};

	const request = async (path, payload) => {
		const response = await fetch(`${window.wrbBooking.restUrl}${path}`, {
			method: "POST",
			headers: {
				"Content-Type": "application/json",
				"X-WP-Nonce": window.wrbBooking.nonce,
			},
			body: JSON.stringify(payload),
		});

		const json = await response.json();
		if (!response.ok) {
			throw new Error(json.message || window.wrbBooking.i18n.genericError);
		}

		return json;
	};

	const applyQuoteResponse = (data, { preserveVehicleSelection = false, advanceToResults = true } = {}) => {
		const previousVehicleId = preserveVehicleSelection ? state.selectedVehicleId : null;

		state.quoteId = data.quote_id;
		state.quote = data.quote;
		state.selectedVehicleId = null;
		state.selectedVehicle = null;

		updateRouteMeta(data.quote);
		drawMapRoute();
		routeSummary.innerHTML = `
			<p><strong>From:</strong> ${escapeHtml(fields.pickup_address.value)}</p>
			<p><strong>To:</strong> ${escapeHtml(fields.dropoff_address.value)}</p>
			<p><strong>Route:</strong> ${escapeHtml(data.quote.route.distance_miles)} miles | ${escapeHtml(data.quote.route.duration_text)}</p>
		`;

		renderVehicles();

		if (previousVehicleId) {
			const matchingVehicle = state.quote.vehicles.find((entry) => Number(entry.vehicle.id) === Number(previousVehicleId)) || null;
			if (matchingVehicle) {
				state.selectedVehicleId = Number(previousVehicleId);
				state.selectedVehicle = matchingVehicle;
				vehicleResults.querySelectorAll("[data-vehicle-id]").forEach((item) => {
					item.classList.toggle("is-selected", Number(item.dataset.vehicleId) === Number(previousVehicleId));
				});
			}
		}

		syncQuoteRequestPanel();
		renderSummary();
		renderReview();

		if (advanceToResults) {
			updateStep(Math.max(3, state.step));
		}
	};

	const calculateQuote = async ({ preserveVehicleSelection = false, advanceToResults = true, showLoading = true } = {}) => {
		if (showLoading) {
			setFeedback(window.wrbBooking.i18n.calculating, false);
		}

		try {
			const payload = getPayload();
			const data = await request("/quote", payload);
			// Ignore a response if the rider edited the route while it was loading.
			if (JSON.stringify(payload) !== JSON.stringify(getPayload())) {
				return;
			}
			applyQuoteResponse(data, { preserveVehicleSelection, advanceToResults });
			setFeedback("");
		} catch (error) {
			setFeedback(error.message, true);
		}
	};

	let quoteRefreshTimeout = null;
	const scheduleQuoteRefresh = () => {
		if (!state.quote || !hasQuoteInputs()) {
			renderReview();
			return;
		}

		window.clearTimeout(quoteRefreshTimeout);
		quoteRefreshTimeout = window.setTimeout(() => {
			calculateQuote({ preserveVehicleSelection: true, advanceToResults: false, showLoading: false });
		}, 250);
	};

	const ensureMap = () => {
		if (!state.googleReady || !routeMap || map) {
			return;
		}

		map = new window.google.maps.Map(routeMap, {
			center: { lat: 40.7128, lng: -74.006 },
			zoom: 11,
			mapTypeControl: false,
			streetViewControl: false,
			fullscreenControl: false,
		});
		if (mapPlaceholder) mapPlaceholder.hidden = true;

		routePolyline = new window.google.maps.Polyline({
			map,
			strokeColor: "#785821",
			strokeOpacity: 0.85,
			strokeWeight: 5,
			icons: [
				{ icon: { path: window.google.maps.SymbolPath.CIRCLE, scale: 5, fillOpacity: 1 }, offset: "0%" },
				{ icon: { path: window.google.maps.SymbolPath.FORWARD_CLOSED_ARROW, scale: 4 }, offset: "100%" },
			],
		});
	};

	const drawMapRoute = () => {
		if (!state.googleReady || !routePolyline || !decodePath) {
			return;
		}
		routePolyline.setPath([]);
		const encoded = state.quote?.route?.encoded_polyline;
		if (!encoded) {
			return;
		}
		const path = decodePath(encoded);
		routePolyline.setPath(path);
		if (path.length) {
			const bounds = new window.google.maps.LatLngBounds();
			path.forEach((point) => bounds.extend(point));
			map.fitBounds(bounds, 40);
		}
	};

	const initAutocomplete = async () => {
		if (autocompleteInitialized) {
			return;
		}
		let PlaceAutocompleteElement;
		try {
			({ PlaceAutocompleteElement } = await window.google.maps.importLibrary("places"));
			await window.google.maps.importLibrary("maps");
			({ encoding: { decodePath } } = await window.google.maps.importLibrary("geometry"));
		} catch (error) {
			setFeedback("Google Maps failed to load. Enable Maps JavaScript API and Places API (New) for the browser key.", true);
			return;
		}
		if (autocompleteInitialized) {
			return;
		}
		autocompleteInitialized = true;
		state.googleReady = true;
		ensureMap();
		drawMapRoute();

		[["pickup_address", "pickup"], ["dropoff_address", "dropoff"]].forEach(([fieldName, prefix]) => {
			const input = fields[fieldName];
			const autocomplete = new PlaceAutocompleteElement({
				includedRegionCodes: ["us"],
			});
			autocomplete.classList.add("wrb-place-autocomplete");
			autocomplete.setAttribute("aria-label", prefix === "pickup" ? "Pickup Location" : "Drop-off Location");
			input.type = "hidden";
			input.after(autocomplete);
			let selectionVersion = 0;
			const invalidate = () => {
				selectionVersion += 1;
				clearLocationSelection(prefix);
				input.value = "";
				state.quote = null;
				state.quoteId = "";
				state.selectedVehicle = null;
				state.selectedVehicleId = null;
				window.clearTimeout(quoteRefreshTimeout);
				drawMapRoute();
				updateRouteMeta();
				renderSummary();
			};
			autocomplete.addEventListener("input", invalidate);
			autocomplete.addEventListener("gmp-error", () => {
				invalidate();
				setFeedback("Address search failed. Check Places API (New), billing, and browser key restrictions.", true);
			});
			autocomplete.addEventListener("gmp-select", async ({ placePrediction }) => {
				invalidate();
				const version = selectionVersion;
				try {
				const place = placePrediction.toPlace();
				await place.fetchFields({ fields: ["id", "formattedAddress", "location", "addressComponents"] });
				if (version !== selectionVersion) {
					return;
				}
				const countryCode = getCountryCodeFromPlace(place);
				if (!place.location || countryCode !== "US") {
					clearLocationSelection(prefix);
					fields[fieldName].value = "";
					setFeedback("Please select a valid United States address.", true);
					return;
				}

				fields[`${prefix}_place_id`].value = place.id || "";
				fields[`${prefix}_country`].value = countryCode;
				fields[`${prefix}_lat`].value = String(place.location.lat());
				fields[`${prefix}_lng`].value = String(place.location.lng());
				fields[fieldName].value = place.formattedAddress || "";
				setFeedback("");
				updateRouteMeta();
				map?.panTo(place.location);
				} catch (error) {
					if (version === selectionVersion) {
						setFeedback("Unable to retrieve this address. Please select it again.", true);
					}
				}
			});
		});
	};

	const loadGoogleMaps = () => {
		if (!window.wrbBooking.browserApiKey) {
			setFeedback("Google Maps browser API key is missing. Add it in Ride Booking Settings.", true);
			return;
		}

		if (window.google?.maps?.importLibrary) {
			initAutocomplete();
			return;
		}

		window.wrbBookingInitMap = initAutocomplete;

		const existingScript = document.querySelector("script[data-wrb-google-maps]");
		if (existingScript) {
			return;
		}

		const script = document.createElement("script");
		script.src = `https://maps.googleapis.com/maps/api/js?key=${encodeURIComponent(window.wrbBooking.browserApiKey)}&loading=async&v=weekly&callback=wrbBookingInitMap`;
		script.async = true;
		script.defer = true;
		script.dataset.wrbGoogleMaps = "true";
		script.onerror = () => {
			setFeedback("Google Maps failed to load. Check browser key restrictions and enabled APIs.", true);
		};
		document.head.appendChild(script);
	};

	serviceCards.forEach((card) => {
		card.addEventListener("click", () => {
			state.serviceId = Number(card.dataset.serviceId);
			state.serviceTitle = card.dataset.serviceTitle || "";
			serviceCards.forEach((item) => item.classList.remove("is-selected"));
			card.classList.add("is-selected");
			syncServiceDependentFields();
			syncQuoteRequestPanel();
			if (serviceNextButton) {
				serviceNextButton.disabled = false;
			}
			renderSummary();
			updateStep(2);
			setFeedback("");
		});
	});

	root.querySelectorAll("[data-next-step]").forEach((button) => {
		button.addEventListener("click", () => {
			if (state.step === 3 && !state.selectedVehicle) {
				setFeedback(window.wrbBooking.i18n.selectVehicle, true);
				return;
			}

			updateStep(Math.min(4, state.step + 1));
			setFeedback("");
		});
	});

	root.querySelectorAll("[data-prev-step]").forEach((button) => {
		button.addEventListener("click", () => updateStep(Math.max(1, state.step - 1)));
	});

	if (fields.pickup_date) {
		fields.pickup_date.addEventListener("change", syncDateConstraints);
	}

	if (fields.child_seat) {
		fields.child_seat.addEventListener("change", syncChildSeatFields);
	}

	if (fields.tip_option) {
		fields.tip_option.addEventListener("change", () => {
			syncTipFields();
			renderReview();
			scheduleQuoteRefresh();
		});
	}

	if (fields.tip_amount) {
		fields.tip_amount.addEventListener("input", () => {
			renderReview();
			scheduleQuoteRefresh();
		});
		fields.tip_amount.addEventListener("change", () => {
			renderReview();
			scheduleQuoteRefresh();
		});
	}

	if (fields.return_trip && fields.return_date) {
		fields.return_trip.addEventListener("change", syncReturnTripFields);
	}

	if (summaryToggle) {
		summaryToggle.addEventListener("click", () => {
			summaryContent.hidden = !summaryContent.hidden;
			syncSummaryVisibility(true);
		});
	}

	pickerFields.forEach((fieldWrap) => {
		const input = fieldWrap.querySelector('input[type="date"], input[type="time"]');
		if (!input) {
			return;
		}

		fieldWrap.addEventListener("click", (event) => {
			if (event.target instanceof HTMLInputElement) {
				return;
			}

			openNativePicker(input);
		});
	});

	pickerInputs.forEach((input) => {
		input.setAttribute("autocomplete", "off");

		if (!supportsProgrammaticPicker(input)) {
			return;
		}

		input.setAttribute("inputmode", "none");
		input.addEventListener("focus", () => openNativePicker(input));
		input.addEventListener("click", () => openNativePicker(input));
		input.addEventListener("keydown", blockManualPickerEntry);
		input.addEventListener("beforeinput", (event) => event.preventDefault());
		input.addEventListener("paste", (event) => event.preventDefault());
	});

	root.querySelector("[data-calculate-quote]").addEventListener("click", async () => {
		await calculateQuote({ preserveVehicleSelection: false, advanceToResults: true, showLoading: true });
	});

	addBookingButton.addEventListener("click", () => {
		if (!state.selectedVehicleId || !state.quoteId) {
			setFeedback(window.wrbBooking.i18n.selectVehicle, true);
			return;
		}

		if (!addToCartForm || !addToCartQuote || !addToCartVehicle || isQuoteOnlyVehicle(state.selectedVehicle)) {
			setFeedback(window.wrbBooking.i18n.genericError, true);
			return;
		}

		addToCartQuote.value = state.quoteId;
		addToCartVehicle.value = String(state.selectedVehicleId);
		addToCartForm.submit();
	});

	updateRouteMeta();
	syncDateConstraints();
	syncChildSeatFields();
	syncTipFields();
	syncSummaryVisibility(false);
	syncSummaryCardVisibility();
	const preselectedServiceId = Number(window.wrbBooking.preselectedServiceId || 0);
	const preselectedServiceCard = preselectedServiceId
		? serviceCards.find((card) => Number(card.dataset.serviceId) === preselectedServiceId) || null
		: getSelectedServiceCard();
	if (preselectedServiceCard) {
		preselectedServiceCard.click();
		// if (preselectedServiceId) {
		// 	updateStep(2);
		// }
	}
	syncServiceDependentFields();
	syncQuoteRequestPanel();
	loadGoogleMaps();
})();
