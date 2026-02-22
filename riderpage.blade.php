<?php
// RiderPage.php
// You can add session checking here later if needed
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Rider Page - Coffee Clock Hagkol</title>

<link rel="stylesheet" href="https://unpkg.com/leaflet/dist/leaflet.css" />
<link rel="stylesheet" href="https://unpkg.com/leaflet-routing-machine/dist/leaflet-routing-machine.css" />

<style>
body, html { 
  font-family: Arial; 
  margin:0; 
  padding:0; 
  height:100%; 
  display:flex; 
  flex-direction:column; 
}
#map { flex:1; }
#controls { 
  padding:10px; 
  text-align:center; 
  background:#111; 
  color:#fff; 
}
input, button { 
  padding:8px; 
  margin:5px; 
  border-radius:5px; 
  border:none; 
}
button { 
  background:#ffb347; 
  cursor:pointer; 
}
#ordersPanel { 
  max-height:200px; 
  overflow-y:auto; 
  background:#222; 
  color:#fff; 
  padding:10px; 
}
.table-container {
  display: block;
  width: 100%;
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}
.table-container table {
  border-collapse: collapse;
  width: 100%;
  min-width: 700px;
  font-size:14px;
}
th, td { 
  border: 1px solid #ccc; 
  padding: 6px; 
  text-align:center;
  white-space: nowrap;
}
th { background:#f2b84b; }
@media(max-width: 768px) {
  .table-container table {
    font-size: 12px;
    min-width: 600px;
  }
  th, td {
    padding: 4px;
  }
  button {
    padding: 6px 8px;
    font-size: 12px;
  }
}
</style>
</head>

<body>

<div id="ordersPanel">
  <h3>🛵 New Orders</h3>
  <div class="table-container">
    <table>
      <thead>
        <tr>
          <th>ID</th>
          <th>Customer</th>
          <th>Address</th>
          <th>Contact</th>
          <th>Details</th>
          <th>Created</th>
          <th>Action</th>
        </tr>
      </thead>
      <tbody id="ordersTable"></tbody>
    </table>
  </div>
</div>

<div id="controls">
  <input type="text" id="orderId" placeholder="Order ID e.g. 1001">
  <input type="text" id="riderId" placeholder="Rider ID e.g. RIDER1">
  <button onclick="startDeliveryFromInputs()">Start Delivery (Manual)</button>
  <div id="status">Waiting...</div>
  <div id="eta"></div>
</div>

<div id="map"></div>

<script src="https://unpkg.com/leaflet/dist/leaflet.js"></script>
<script src="https://unpkg.com/leaflet-routing-machine/dist/leaflet-routing-machine.js"></script>

<script>

    <script>
/* Initialize Map */
let map = L.map("map").setView([7.9234118, 125.0910293], 18);

map._layersMaxZoom = null; // disables default location marker zoom behavior

L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
  attribution: "&copy; OpenStreetMap contributors"
}).addTo(map);

/* Coffee Clock Shop Coordinates */
let shopLat = 7.9234118;
let shopLng = 125.0910293;

/* ✅ INSERT HERE — Custom Rider Icon */
const riderIcon = L.icon({
  iconUrl: 'delivery.png',   // path to your image
  iconSize: [110, 110],     // ✅ BIGGER (covers blue dot)
  iconAnchor: [55, 55],     // ✅ center the icon exactly on GPS
  popupAnchor: [0, -55]
});

/* ☕ Coffee Clock Shop Icon */
const coffeeClockIcon = L.icon({
  iconUrl: 'CCLOGO.jpg',   // filename must match exactly
  iconSize: [35, 35],
iconAnchor: [17, 35],
popupAnchor: [0, -40]

});

/* Shop Marker */
let shopMarker = L.marker(
  [shopLat, shopLng],
  { icon: coffeeClockIcon }
).addTo(map)
 .bindPopup("Coffee Clock - Hagkol")
 .openPopup();

let pathLine = L.polyline([], {color:'blue'}).addTo(map);

let routeControl;
let activeOrderId = null;
let activeRiderId = null;
let destination = null;
let delivered = false;
let previousOrderIds = [];

/* Load Orders Dynamically with Highlight */
function loadOrders() {
  fetch("get_orders.php")
    .then(res => res.json())
    .then(data => {
      if(!Array.isArray(data)) data = [];
      let rows = "";
      let newOrderIds = data.map(order => Number(order.id));

      data.forEach(order => {
        let isNew = !previousOrderIds.includes(Number(order.id));
        rows += `
          <tr style="${isNew ? '' : ''}" id="order-${order.id}">
            <td>${order.id}</td>
            <td>${order.customer_name}</td>
            <td>${order.customer_address}</td>
            <td>${order.contact_number}</td>
            <td>${order.order_details || 'No details'}</td>
            <td>${order.created_at}</td>
            <td><button class="startDeliveryBtn">🚚 Start Delivery</button></td>
          </tr>
        `;
      });

      document.getElementById("ordersTable").innerHTML = rows;

      // Attach click handlers safely
      document.querySelectorAll(".startDeliveryBtn").forEach((btn, index) => {
        btn.addEventListener("click", () => {
          const order = data[index];
          startDelivery(order.id, order.customer_name, order.customer_address);
        });
      });

      // Highlight new orders briefly
      data.forEach(order => {
        let isNew = !previousOrderIds.includes(Number(order.id));
        if(isNew){
          setTimeout(() => {
            const row = document.getElementById(`order-${order.id}`);
            if(row) row.style.backgroundColor = '';
          }, 3000);
        }
      });

      // Scroll to last order
      const tableBody = document.getElementById("ordersTable");
      if(tableBody.lastChild) tableBody.lastChild.scrollIntoView({behavior: "smooth"});

      previousOrderIds = newOrderIds;
    })
    .catch(err => console.error("Error loading orders:", err));
}
setInterval(loadOrders, 5000);
loadOrders();

/* Manual Start Delivery */
function startDeliveryFromInputs(){
  const orderId = document.getElementById('orderId').value.trim();
  const riderId = document.getElementById('riderId').value.trim();
  const custAddress = prompt("Enter Customer Address:");

  if(!orderId || !riderId || !custAddress){ alert("Fill all fields!"); return; }

  geocodeAddress(custAddress, (lat, lng) => {
    beginRoute(orderId, riderId, lat, lng);
  });
}

/* Start Delivery from Orders Table */
function startDelivery(orderId, customerName, customerAddress){
  const riderId = prompt("Enter your Rider ID:");
  if(!riderId) return;

  geocodeAddress(customerAddress, (lat, lng) => {
    beginRoute(orderId, riderId, lat, lng);
  });
}

/* Geocode address via PHP */
function geocodeAddress(address, callback){
  fetch("geocode.php?address=" + encodeURIComponent(address))
    .then(res => res.json())
    .then(data => {
      if(data.success){
        callback(parseFloat(data.lat), parseFloat(data.lon));
      } else {
        alert("⚠️ Geocoding failed: " + data.error);
      }
    })
    .catch(err => alert("Geocoding error: " + err));
}

function beginRoute(orderId, riderId, custLat, custLng){
    if (riderLat === null || riderLng === null){
        alert("⚠️ GPS not ready yet. Please wait a moment.");
        return;
    }

    document.getElementById('status').textContent = `Delivering Order ${orderId}`;
    activeOrderId = orderId;
    activeRiderId = riderId;
    destination = [custLat, custLng];
    delivered = false;

    if(routeControl) map.removeControl(routeControl);

    routeControl = L.Routing.control({
        waypoints: [
            L.latLng(riderLat, riderLng),
            L.latLng(custLat, custLng)
        ],
        routeWhileDragging: false,
        addWaypoints: false,
        draggableWaypoints: false,
        fitSelectedRoutes: true
    }).addTo(map);
}

let riderLat = null;
let riderLng = null;
let riderMarker = null;

if (navigator.geolocation) {
  navigator.geolocation.watchPosition(
    (pos) => {
      // Get rider's current coordinates
      riderLat = pos.coords.latitude;
      riderLng = pos.coords.longitude;

      // Only create the motor marker once
      if (!riderMarker) {
        riderMarker = L.marker([riderLat, riderLng], {
          icon: riderIcon,
          zIndexOffset: 1000  
        }).addTo(map).bindPopup("Delivery Rider");

        map.setView([riderLat, riderLng], 16);
      } else {
        // Update position as rider moves
        riderMarker.setLatLng([riderLat, riderLng]);
      }

      // Add to path polyline
      pathLine.addLatLng([riderLat, riderLng]);

      // Pan map to rider
      map.panTo([riderLat, riderLng]);

      // Active delivery update
      if (activeOrderId && activeRiderId && !delivered && destination) {

        // Send current GPS to backend
        fetch("Delivery.php", {
          method:"POST",
          headers: {"Content-Type":"application/json"},
          body: JSON.stringify({ 
            order_id: activeOrderId, 
            rider_id: activeRiderId, 
            latitude: riderLat, 
            longitude: riderLng 
          })
        });

        // Calculate ETA
        let remainingDistance = distanceMeters(riderLat, riderLng, destination[0], destination[1]);
        let etaMinutes = Math.ceil(remainingDistance / (40 * 1000 / 60)); // ~40 km/h
        document.getElementById('eta').textContent = `ETA: ~${etaMinutes} min`;

        // Auto-deliver if within 50m
        if (remainingDistance < 50) {
          delivered = true;
          document.getElementById('status').textContent = `✅ Order ${activeOrderId} Delivered!`;
          document.getElementById('eta').textContent = ``;

          fetch("Delivery.php", {
            method:"POST",
            headers: {"Content-Type":"application/json"},
            body: JSON.stringify({ order_id: activeOrderId, rider_id: activeRiderId, delivered: true })
          });

          alert(`✅ Order ${activeOrderId} has been delivered!`);
        }
      }
    },
    (err) => { alert("⚠️ Location access denied or unavailable. Please enable GPS."); },
    { enableHighAccuracy: true }
  );
} else {
  alert("⚠️ Your browser does not support geolocation.");
}


/* Distance function */
function distanceMeters(lat1,lng1,lat2,lng2){
  const R = 6371000;
  const dLat = (lat2-lat1)*Math.PI/180;
  const dLng = (lng2-lng1)*Math.PI/180;
  const a = Math.sin(dLat/2)**2 + Math.cos(lat1*Math.PI/180)*Math.cos(lat2*Math.PI/180)*Math.sin(dLng/2)**2;
  const c = 2*Math.atan2(Math.sqrt(a), Math.sqrt(1-a));
  return R*c;
}

</script>

</body>
</html>