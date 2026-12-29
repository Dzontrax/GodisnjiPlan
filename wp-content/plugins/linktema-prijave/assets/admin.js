document.addEventListener("DOMContentLoaded", function () {
  const form = document.getElementById("linktema-calculation-form");
  if (!form) return;

  const surcharge = document.getElementById("linktema-transport-surcharge");
  const manual = document.getElementById("linktema-transport-surcharge-is-manual");
  const distance = document.getElementById("linktema-estimated-distance");
  const toll = document.getElementById("linktema-toll-cost");
  const estimate = form.querySelector(".linktema-transport-cost-estimate");
  const seats = document.getElementById("linktema-free-seats");
  const basePrice = Number(form.dataset.basePrice);
  const costPerKm = Number(estimate.dataset.costPerKm);
  const consumption = Number(estimate.dataset.consumption);
  const fuelPrice = Number(estimate.dataset.fuelPrice);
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
    const fullPrice = km * costPerKm;
    const cost = (km / 100) * consumption * fuelPrice + Number(toll.value);
    const perPerson = Number(surcharge.value);
    let passengers = 0;
    let total = 0;

    rows.forEach((row) => {
      const usesVan = row.transport.value === "nas_prevoz";
      const price = basePrice + (usesVan ? perPerson : 0);
      row.price.textContent = money(price);
      if (row.isNew && !Array.from(row.names).some((input) => input.value.trim())) {
        row.remaining.textContent = "—";
        return;
      }
      row.remaining.textContent = money(Math.max(0, price - Number(row.paid.value)));
      total += price;
      if (usesVan) passengers++;
    });

    const revenue = passengers * perPerson;
    seats.textContent = Math.max(0, Number(seats.dataset.capacity) - passengers);
    document.getElementById("linktema-van-passengers").textContent = passengers;
    document.getElementById("linktema-transport-cost-total").textContent = money(cost);
    document.getElementById("linktema-transport-full-price").textContent = money(fullPrice);
    document.getElementById("linktema-transport-revenue").textContent = money(revenue);
    document.getElementById("linktema-transport-profit").textContent = money(revenue - cost);
    document.getElementById("linktema-total-price").textContent = money(total);
  }

  distance.addEventListener("input", function () {
    manual.value = "0";
    surcharge.value = (Number(distance.value) * costPerKm / plannedPassengers).toFixed(2);
    refresh();
  });
  surcharge.addEventListener("input", function () {
    manual.value = "1";
    refresh();
  });
  toll.addEventListener("input", refresh);
  rows.forEach((row) => {
    row.transport.addEventListener("change", refresh);
    row.paid.addEventListener("input", refresh);
    if (row.isNew) row.names.forEach((input) => input.addEventListener("input", refresh));
  });
});
