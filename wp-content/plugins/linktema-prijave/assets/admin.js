document.addEventListener("DOMContentLoaded", function () {
  const form = document.getElementById("linktema-calculation-form");
  if (!form) return;
  const picker = form.querySelector(".linktema-column-picker");
  const table = form.querySelector(".linktema-calculation-table");
  const choices = Array.from(picker.querySelectorAll('input[type="checkbox"]'));
  function updateColumns() {
    choices.forEach((choice, index) => {
      table.querySelectorAll("tr").forEach((row) => {
        if (row.children[index]) row.children[index].hidden = !choice.checked;
      });
      const column = table.querySelectorAll("col")[index];
      if (column) column.style.display = choice.checked ? "" : "none";
    });
  }
  choices.forEach((choice) => choice.addEventListener("change", updateColumns));
  updateColumns();

  const surcharge = document.getElementById("linktema-transport-surcharge");
  const manual = document.getElementById("linktema-transport-surcharge-is-manual");
  const autoButton = document.getElementById("linktema-auto-surcharge");
  const mode = document.getElementById("linktema-transport-type");
  const tabs = Array.from(form.querySelectorAll(".linktema-transport-tabs [role=tab]"));
  const panel = document.getElementById("linktema-transport-panel");
  const fields = document.querySelectorAll(".linktema-calculation-detail [data-transport-types]");
  const rental = document.getElementById("linktema-van-rental-cost");
  const ticket = document.getElementById("linktema-flight-ticket-cost");
  const extras = document.getElementById("linktema-flight-extra-cost");
  const distance = document.getElementById("linktema-estimated-distance");
  const toll = document.getElementById("linktema-toll-cost");
  const estimate = form.querySelector(".linktema-transport-cost-estimate");
  const seats = document.getElementById("linktema-free-seats");
  const basePrice = Number(form.dataset.basePrice);
  const costPerKm = Number(estimate.dataset.costPerKm);
  const consumption = Number(estimate.dataset.consumption);
  const fuelPrice = document.getElementById("linktema-fuel-price");
  const plannedPassengers = Number(surcharge.dataset.passengers);
  const formatter = new Intl.NumberFormat("sr-RS", { maximumFractionDigits: 0 });
  const money = (value) => formatter.format(value) + " RSD";

  const rows = Array.from(form.querySelectorAll(".linktema-calculation-table tbody tr"), (row) => ({
    transport: row.querySelector(".linktema-transport"),
    paid: row.querySelector(".linktema-paid"),
    price: row.querySelector(".linktema-row-price"),
    remaining: row.querySelector(".linktema-row-remaining"),
    names: row.querySelectorAll('input[name$="[first_name]"], input[name$="[last_name]"]'),
    isNew: row.classList.contains("linktema-new-row"),
  }));

  function refresh() {
    const km = Number(distance.value);
    const flight = mode.value === "flight";
    const rented = mode.value === "rental";
    const vanCost = (km / 100) * consumption * Number(fuelPrice.value) + Number(toll.value) + (rented ? Number(rental.value) : 0);
    const fullPrice = rented ? vanCost : km * costPerKm;
    const flightPrice = Number(ticket.value) + Number(extras.value);
    const automatic = flight ? flightPrice : fullPrice / plannedPassengers;
    if (manual.value !== "1") surcharge.value = (Math.round((automatic + Number.EPSILON) * 100) / 100).toFixed(2);
    autoButton.hidden = manual.value !== "1";
    const perPerson = Number(surcharge.value);
    let passengers = 0;
    let total = 0;

    rows.forEach((row) => {
      const usesTransport = row.transport.value === "nas_prevoz";
      const price = basePrice + (usesTransport ? perPerson : 0);
      row.price.textContent = money(price);
      if (row.isNew && !Array.from(row.names).some((input) => input.value.trim())) {
        row.remaining.textContent = "—";
        return;
      }
      row.remaining.textContent = money(Math.max(0, price - Number(row.paid.value)));
      total += price;
      if (usesTransport) passengers++;
    });

    const revenue = passengers * perPerson;
    const cost = flight ? flightPrice * passengers : vanCost;
    seats.textContent = Math.max(0, Number(seats.dataset.capacity) - passengers);
    document.getElementById("linktema-van-passengers").textContent = passengers;
    document.getElementById("linktema-transport-cost-total").textContent = money(cost);
    document.getElementById("linktema-transport-full-price").textContent = money(fullPrice);
    document.getElementById("linktema-transport-revenue").textContent = money(revenue);
    document.getElementById("linktema-transport-profit").textContent = money(revenue - cost);
    document.getElementById("linktema-total-price").textContent = money(total);
  }

  function showTransportFields() {
    fields.forEach((field) => {
      field.hidden = !field.dataset.transportTypes.split(" ").includes(mode.value);
      // Keep inactive values in the form without letting hidden fields block a save.
      const input = field.querySelector("input");
      if (input) input.readOnly = field.hidden;
    });
    refresh();
  }

  // A manual price only belongs to its own mode, even when comparing options.
  const overrides = new Map();
  function selectTab(tab) {
    if (mode.value === tab.dataset.mode) return;
    if (manual.value === "1") overrides.set(mode.value, surcharge.value);
    else overrides.delete(mode.value);
    mode.value = tab.dataset.mode;
    tabs.forEach((item) => {
      item.classList.toggle("active", item === tab);
      item.setAttribute("aria-selected", String(item === tab));
      item.tabIndex = item === tab ? 0 : -1;
    });
    panel.setAttribute("aria-labelledby", tab.id);
    manual.value = overrides.has(mode.value) ? "1" : "0";
    if (manual.value === "1") surcharge.value = overrides.get(mode.value);
    showTransportFields();
  }
  tabs.forEach((tab, index) => {
    tab.addEventListener("click", () => selectTab(tab));
    tab.addEventListener("keydown", (event) => {
      const next = {
        ArrowLeft: (index + tabs.length - 1) % tabs.length,
        ArrowRight: (index + 1) % tabs.length,
        Home: 0,
        End: tabs.length - 1,
      }[event.key];
      if (next === undefined) return;
      event.preventDefault();
      tabs[next].focus();
      selectTab(tabs[next]);
    });
  });
  autoButton.addEventListener("click", function () {
    manual.value = "0";
    refresh();
  });
  surcharge.addEventListener("input", function () {
    manual.value = "1";
    refresh();
  });
  [distance, fuelPrice, toll, rental, ticket, extras].forEach((field) => field.addEventListener("input", refresh));
  rows.forEach((row) => {
    row.transport.addEventListener("change", refresh);
    row.paid.addEventListener("input", refresh);
    if (row.isNew) row.names.forEach((input) => input.addEventListener("input", refresh));
  });
  showTransportFields();
});
