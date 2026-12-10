document.addEventListener("DOMContentLoaded", function () {
  const form = document.getElementById("linktema-calculation-form");
  if (!form) return;

  const transportSurcharge = document.getElementById("linktema-transport-surcharge");
  const total = document.getElementById("linktema-total-price");
  const basePrice = Number(form.dataset.basePrice || 0);
  const formatter = new Intl.NumberFormat("sr-RS", {
    maximumFractionDigits: 0,
  });

  function rowPrice(row) {
    const transport = row.querySelector(".linktema-transport");
    return basePrice + (transport && transport.value === "nas_prevoz"
      ? Number(transportSurcharge.value) || 0
      : 0);
  }

  function refreshTotal() {
    let sum = 0;
    form
      .querySelectorAll(
        ".linktema-calculation-table tbody tr:not(.linktema-new-row)",
      )
      .forEach(function (row) {
        sum += rowPrice(row);
      });
    total.textContent = formatter.format(sum) + " RSD";
  }

  function refreshRow(row) {
    const paid = row.querySelector(".linktema-paid");
    const priceCell = row.querySelector(".linktema-row-price");
    const remaining = row.querySelector(".linktema-row-remaining");
    if (!priceCell) return;
    const price = rowPrice(row);
    priceCell.textContent = formatter.format(price) + " RSD";
    if (paid && remaining)
      remaining.textContent =
        formatter.format(Math.max(0, price - (Number(paid.value) || 0))) +
        " RSD";
    refreshTotal();
  }

  form
    .querySelectorAll(".linktema-calculation-table tbody tr")
    .forEach(function (row) {
      const transport = row.querySelector(".linktema-transport");
      const paid = row.querySelector(".linktema-paid");
      if (transport)
        transport.addEventListener("change", function () {
          refreshRow(row);
        });
      if (paid)
        paid.addEventListener("input", function () {
          refreshRow(row);
        });
    });
  transportSurcharge.addEventListener("input", function () {
    form
      .querySelectorAll(".linktema-calculation-table tbody tr")
      .forEach(refreshRow);
  });
});
