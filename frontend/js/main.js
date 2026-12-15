const API_BASE = "../backend";

async function getListings(category = "all", status = "available") {
  const endpoint = new URL(`${API_BASE}/get_listings.php`, window.location.href);
  endpoint.searchParams.set("category", category);
  endpoint.searchParams.set("status", status);

  const response = await fetch(endpoint);
  const payload = await response.json();

  if (!response.ok || !payload.ok) {
    throw new Error(payload.error || "Could not load produce listings.");
  }

  return Array.isArray(payload.data) ? payload.data : [];
}

function createListingCard(item) {
  const card = document.createElement("article");
  card.className = "listing-card";

  const title = document.createElement("h3");
  title.textContent = item.crop_name;

  const category = document.createElement("p");
  category.textContent = `Category: ${item.category}`;

  const quantity = document.createElement("p");
  quantity.textContent = `Available: ${item.quantity_kg} kg`;

  const price = document.createElement("p");
  price.textContent = `Price: ${item.price_per_kg} / kg`;

  const farmer = document.createElement("p");
  farmer.textContent = `Farmer: ${item.farmer_name}${item.farmer_region ? ` (${item.farmer_region})` : ""}`;

  const location = document.createElement("p");
  if (item.location_note) {
    location.textContent = `Location: ${item.location_note}`;
  }

  const link = document.createElement("a");
  link.href = `pages/products.html?listing_id=${encodeURIComponent(item.listing_id)}`;
  link.className = "btn";
  link.textContent = "View / Order";

  card.append(title, category, quantity, price, farmer);
  if (item.location_note) {
    card.append(location);
  }
  card.append(link);

  return card;
}

function renderListings(items, container, statusEl, activeCategory) {
  container.innerHTML = "";

  if (!items.length) {
    statusEl.textContent =
      activeCategory === "all"
        ? "No available produce listings right now."
        : `No available listings found in "${activeCategory}".`;
    return;
  }

  statusEl.textContent =
    activeCategory === "all"
      ? `Showing ${items.length} available listing(s)`
      : `Showing ${items.length} listing(s) in "${activeCategory}"`;

  const fragment = document.createDocumentFragment();
  for (const item of items) {
    fragment.appendChild(createListingCard(item));
  }
  container.appendChild(fragment);
}

document.addEventListener("DOMContentLoaded", () => {
  const listingsContainer = document.getElementById("featured-listings");
  const statusEl = document.getElementById("listings-status");
  const resetBtn = document.getElementById("reset-category-btn");
  const categoryCards = document.querySelectorAll(".category-card[data-category]");

  if (!listingsContainer || !statusEl) return;

  let currentCategory = "all";

  async function loadAndRender(category) {
    currentCategory = category;
    statusEl.textContent = "Loading produce listings...";

    try {
      const items = await getListings(currentCategory, "available");
      renderListings(items, listingsContainer, statusEl, currentCategory);
    } catch (error) {
      listingsContainer.innerHTML = "";
      statusEl.textContent = error.message;
    }
  }

  for (const card of categoryCards) {
    card.style.cursor = "pointer";
    card.addEventListener("click", () => {
      const selectedCategory = card.dataset.category || "all";
      loadAndRender(selectedCategory);
      listingsContainer.scrollIntoView({ behavior: "smooth", block: "start" });
    });
  }

  if (resetBtn) {
    resetBtn.addEventListener("click", () => {
      loadAndRender("all");
    });
  }

  loadAndRender("all");
});
