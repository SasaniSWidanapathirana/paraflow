const COLORS = {
  navy: "#13135e",
  red: "#e8202a",
  blue: "#4a3fe0",
  orange: "#f26b1d",
  grey: "#d9dbe8",
};

Chart.defaults.font.family = "Poppins, sans-serif";

/* ---------- Medical Benefit Balance donut ---------- */
new Chart(document.getElementById("benefitChart"), {
  type: "doughnut",
  data: {
    labels: ["Remaining", "Claimed"],
    datasets: [{
      data: [57500, 42500],
      backgroundColor: [COLORS.navy, COLORS.red],
      borderWidth: 0,
    }],
  },
  options: {
    cutout: "68%",
    maintainAspectRatio: false,
    plugins: { legend: { display: false } },
  },
});

/* ---------- Requests by Status donut ---------- */
new Chart(document.getElementById("statusChart"), {
  type: "doughnut",
  data: {
    labels: ["Approved", "Pending", "Returned", "Rejected", "Draft"],
    datasets: [{
      data: [7, 3, 1, 1, 2],
      backgroundColor: [COLORS.navy, COLORS.blue, COLORS.orange, COLORS.red, COLORS.grey],
      borderColor: "#fff",
      borderWidth: 2,
    }],
  },
  options: {
    cutout: "62%",
    maintainAspectRatio: false,
    plugins: { legend: { display: false } },
  },
});

/* ---------- Monthly line / area chart ---------- */
const lineCtx = document.getElementById("monthlyChart").getContext("2d");

const navyFill = lineCtx.createLinearGradient(0, 0, 0, 220);
navyFill.addColorStop(0, "rgba(19,19,94,0.28)");
navyFill.addColorStop(1, "rgba(19,19,94,0.02)");

const redFill = lineCtx.createLinearGradient(0, 0, 0, 220);
redFill.addColorStop(0, "rgba(232,32,42,0.22)");
redFill.addColorStop(1, "rgba(232,32,42,0.02)");

// Vertical hover line plugin
const hoverLine = {
  id: "hoverLine",
  afterDatasetsDraw(chart) {
    const active = chart.tooltip?.getActiveElements?.();
    if (!active || !active.length) return;
    const { ctx, chartArea } = chart;
    const x = active[0].element.x;
    ctx.save();
    ctx.strokeStyle = COLORS.navy;
    ctx.lineWidth = 1;
    ctx.beginPath();
    ctx.moveTo(x, chartArea.top);
    ctx.lineTo(x, chartArea.bottom);
    ctx.stroke();
    ctx.restore();
  },
};

new Chart(lineCtx, {
  type: "line",
  data: {
    labels: ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov"],
    datasets: [
      {
        label: "Purchases",
        data: [15000, 34000, 52000, 31000, 66200, 42000, 26000, 56000, 41000, 22000, 40000],
        borderColor: COLORS.navy,
        backgroundColor: navyFill,
        fill: true,
        tension: 0.42,
        borderWidth: 2,
        pointRadius: 0,
        pointHoverRadius: 5,
        pointHoverBackgroundColor: COLORS.navy,
      },
      {
        label: "Medical claims",
        data: [8000, 18000, 9000, 24000, 13000, 31000, 12000, 18000, 10000, 23000, null],
        borderColor: COLORS.red,
        backgroundColor: redFill,
        fill: true,
        tension: 0.42,
        borderWidth: 2,
        pointRadius: 0,
        pointHoverRadius: 5,
        pointHoverBackgroundColor: COLORS.red,
      },
    ],
  },
  options: {
    maintainAspectRatio: false,
    interaction: { mode: "index", intersect: false },
    plugins: {
      legend: { display: false },
      tooltip: {
        backgroundColor: COLORS.navy,
        padding: 10,
        cornerRadius: 6,
        titleFont: { weight: "600" },
        callbacks: {
          label: (c) => ` ${c.dataset.label}: LKR ${c.parsed.y.toLocaleString()}`,
        },
      },
    },
    scales: {
      x: {
        grid: { display: false },
        border: { display: false },
        ticks: { color: "#9a9cb3", font: { size: 11 } },
      },
      y: {
        min: 0,
        max: 80000,
        ticks: { stepSize: 20000, color: "#9a9cb3", font: { size: 11 }, callback: (v) => v.toLocaleString() },
        grid: { color: "#eceef5" },
        border: { display: false },
      },
    },
  },
  plugins: [hoverLine],
});

/* ---------- Recent requests table ---------- */
const requests = [
  { id: "MC-2026-0142", type: "Medical", color: COLORS.red, title: "OPD Consultation", date: "14 Oct 2026", amount: 8750, stage: ["n", "n", "r", ""], stageText: "Finance", status: "Pending" },
  { id: "PR-2026-0087", type: "IT Equipment", color: COLORS.navy, title: '27" Monitor × 2', date: "10 Oct 2026", amount: 148000, stage: ["n", "r", ""], stageText: "Dept. Head", status: "Pending" },
  { id: "MC-2026-0131", type: "Medical", color: COLORS.red, title: "Dental Treatment", date: "02 Oct 2026", amount: 15200, stage: ["n", "r", ""], stageText: "Employee", status: "Returned" },
  { id: "PR-2026-0074", type: "Networking", color: COLORS.blue, title: "PoE Switch 24-port", date: "21 Sep 2026", amount: 96500, stage: ["n", "n", "n"], stageText: "Completed", status: "Approved" },
  { id: "PR-2026-0069", type: "Office Supplies", color: COLORS.orange, title: "Whiteboard & markers", date: "12 Sep 2026", amount: 12400, stage: ["n", "r"], stageText: "Dept. Head", status: "Rejected" },
];

const tbody = document.getElementById("requestsBody");
tbody.innerHTML = requests.map((r) => `
  <tr>
    <td class="id">${r.id}</td>
    <td><span class="type"><span class="sq" style="background:${r.color}"></span>${r.type}</span></td>
    <td>${r.title}</td>
    <td>${r.date}</td>
    <td>${r.amount.toLocaleString("en-US", { minimumFractionDigits: 2 })}</td>
    <td><span class="stage">${r.stage.map((s) => `<i class="${s}"></i>`).join("")}<span>${r.stageText}</span></span></td>
    <td><span class="badge ${r.status.toLowerCase()}">${r.status}</span></td>
  </tr>
`).join("");

/* ---------- Sidebar toggle ---------- */
document.getElementById("sidebarToggle").addEventListener("click", () => {
  document.querySelector(".app").classList.toggle("collapsed");
});

/* ---------- Menu active state ---------- */
document.querySelectorAll(".menu-item").forEach((item) => {
  item.addEventListener("click", (e) => {
    e.preventDefault();
    document.querySelectorAll(".menu-item").forEach((i) => i.classList.remove("active"));
    item.classList.add("active");
  });
});

/* ---------- "/" focuses search ---------- */
document.addEventListener("keydown", (e) => {
  if (e.key === "/" && document.activeElement.tagName !== "INPUT") {
    e.preventDefault();
    document.querySelector(".search input").focus();
  }
});
