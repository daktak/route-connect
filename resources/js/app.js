import Alpine from 'alpinejs';
import 'leaflet/dist/leaflet.css';
import L from 'leaflet';
import {
    Chart,
    CategoryScale,
    LinearScale,
    LineController,
    LineElement,
    PointElement,
    Legend,
    Title,
    Tooltip,
} from 'chart.js';

Chart.register(
    CategoryScale,
    LinearScale,
    LineController,
    LineElement,
    PointElement,
    Legend,
    Title,
    Tooltip,
);

window.Alpine = Alpine;
window.Chart = Chart;
window.L = L;

const isAuthenticated = () => document.querySelector('meta[name="user-authenticated"]')?.content === '1';

// Prefix internal URLs with the app base path (supports sub-directory deployments)
const appBaseUrl = (document.querySelector('meta[name="app-base-url"]')?.content || '').replace(/\/+$/, '');
const appUrl = (path) => `${appBaseUrl}/${String(path).replace(/^\/+/, '')}`;

// Fix Leaflet marker icon paths
import markerIcon from 'leaflet/dist/images/marker-icon.png';
import markerIcon2x from 'leaflet/dist/images/marker-icon-2x.png';
import markerShadow from 'leaflet/dist/images/marker-shadow.png';

delete L.Icon.Default.prototype._getIconUrl;
L.Icon.Default.mergeOptions({
    iconRetinaUrl: markerIcon2x,
    iconUrl: markerIcon,
    shadowUrl: markerShadow,
});

// Alpine Components

// Route filter sidebar
Alpine.data('routeFilters', () => ({
    filters: {
        search: '',
        difficulty: '',
        minDistance: '',
        maxDistance: '',
        minElevation: '',
        maxElevation: '',
        features: [],
        sort: 'newest',
    },
    availableFeatures: [
        { value: 'gravel', label: 'Gravel' },
        { value: 'steep', label: 'Steep Climbs' },
        { value: 'technical', label: 'Technical' },
        { value: 'scenic', label: 'Scenic' },
        { value: 'road', label: 'Road' },
        { value: 'bikepath', label: 'Bike Path' },
        { value: 'water', label: 'Water Crossings' },
        { value: 'cafe', label: 'Cafe Stops' },
        { value: 'shop', label: 'Bike Shop' },
        { value: 'mtb', label: 'Mountain Bike' },
    ],

    init() {
        // Load filters from URL
        const params = new URLSearchParams(window.location.search);
        Object.keys(this.filters).forEach(key => {
            const value = params.get(key);
            if (value) {
                this.filters[key] = key === 'features' ? value.split(',') : value;
            }
        });

        // All features ticked by default (== no feature filter)
        if (this.filters.features.length === 0) {
            this.filters.features = this.availableFeatures.map(f => f.value);
        }
    },

    save() {
        if (!isAuthenticated()) return Promise.resolve();

        const features = Array.isArray(this.filters.features) ? this.filters.features : [];
        const payload = {
            ...this.filters,
            features: features.length === this.availableFeatures.length ? [] : features,
        };

        return fetch(appUrl('/preferences/route-filters'), {
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
            },
            body: JSON.stringify({ filters: payload }),
            keepalive: true,
        }).catch(() => {});
    },

    applyFilters() {
        const params = new URLSearchParams();
        const allFeatures = this.availableFeatures.map(f => f.value);

        Object.entries(this.filters).forEach(([key, value]) => {
            if (key === 'features') {
                if (Array.isArray(value) && value.length > 0 && value.length < allFeatures.length) {
                    params.set(key, value.join(','));
                }
                return;
            }
            if (value !== '' && value !== null && value !== undefined) {
                if (key === 'sort' && value === 'newest') {
                    return;
                }
                params.set(key, value);
            }
        });

        const qs = params.toString();
        const newUrl = `${window.location.pathname}${qs ? '?' + qs : ''}`;
        const currentUrl = window.location.pathname + window.location.search;

        if (newUrl !== currentUrl) {
            this.save().finally(() => {
                window.location.href = newUrl;
            });
        } else {
            this.save();
        }
    },

    clearFilters() {
        Object.keys(this.filters).forEach(key => {
            this.filters[key] = Array.isArray(this.filters[key])
                ? this.availableFeatures.map(f => f.value)
                : (key === 'sort' ? 'newest' : '');
        });
        this.applyFilters();
    },

    hasActiveFilters() {
        const otherActive = Object.entries(this.filters)
            .filter(([key, value]) => key !== 'features')
            .some(([, value]) => value !== '');

        const featureFilterActive = this.filters.features.length > 0
            && this.filters.features.length < this.availableFeatures.length;

        return otherActive || featureFilterActive;
    },

    toggleFeature(feature) {
        const idx = this.filters.features.indexOf(feature);
        if (idx > -1) {
            this.filters.features.splice(idx, 1);
        } else {
            this.filters.features.push(feature);
        }
    },
}));

// Leaflet Map Component
Alpine.data('routeMap', (config = {}) => ({
    map: null,
    routesLayer: null,
    featuresLayer: null,
    selectedRoute: null,
    sidebarOpen: false,
    userMarker: null,
    userLocated: false,
    routes: config.routes ?? [],
    selectedRouteId: config.selectedRouteId ?? null,
    routeGeometry: config.routeGeometry ?? null,
    difficulty: config.difficulty ?? 'moderate',
    meetingPoint: config.meetingPoint ?? null,

    init() {
        // Map initialization happens on the map element via x-init="initMap($el)".
    },

    initMap(el = null) {
        const container = el || this.$refs.map || this.$el;

        this.map = L.map(container, {
            zoomControl: true,
            scrollWheelZoom: true,
        }).setView([47.0, 8.0], 6);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
            maxZoom: 19,
        }).addTo(this.map);

        this.routesLayer = L.featureGroup().addTo(this.map);
        this.featuresLayer = L.layerGroup().addTo(this.map);

        this.$watch('routes', () => this.renderRoutes());
        this.$watch('selectedRouteId', () => this.highlightSelectedRoute());

        this.renderRoutes();
        this.renderRouteGeometry();
        this.renderMeetingPoint();
        this.locateUser();
    },

    locateUser() {
        if (!navigator.geolocation) return;

        navigator.geolocation.getCurrentPosition(
            (position) => {
                const { latitude, longitude } = position.coords;
                this.userLocated = true;

                if (this.userMarker) {
                    this.map.removeLayer(this.userMarker);
                }

                this.userMarker = L.circleMarker([latitude, longitude], {
                    radius: 8,
                    color: '#1d4ed8',
                    fillColor: '#3b82f6',
                    fillOpacity: 0.9,
                    weight: 2,
                }).addTo(this.map).bindPopup('You are here');

                this.map.setView([latitude, longitude], 11);
            },
            () => {
                // Permission denied or unavailable: keep the default view.
            },
            { enableHighAccuracy: true, timeout: 10000, maximumAge: 60000 }
        );
    },

    renderRoutes() {
        this.routesLayer.clearLayers();

        if (!this.routes || !this.routes.length) return;

        this.routes.forEach(route => {
            if (!route.geometry) return;

            const color = this.getDifficultyColor(route.difficulty);
            const geojson = L.geoJSON(route.geometry, {
                style: {
                    color: color,
                    weight: 3,
                    opacity: 0.8,
                },
                onEachFeature: (feature, layer) => {
                    layer.on('click', () => {
                        this.selectRoute(route);
                    });
                    layer.bindPopup(this.createRoutePopup(route));
                },
            });
            geojson.addTo(this.routesLayer);
        });

        if (!this.userLocated) {
            this.fitBounds();
        }
    },

    createRoutePopup(route) {
        return `
            <div class="p-2 min-w-[200px]">
                <h3 class="font-semibold text-gray-900">${route.name}</h3>
                <div class="text-sm text-gray-600 mt-1 space-y-1">
                    <div>${route.distance_km} km • ${route.elevation_gain_m}m ↑</div>
                    <div class="capitalize">${route.difficulty}</div>
                    ${route.avg_rating ? `<div>⭐ ${route.avg_rating} (${route.rating_count})</div>` : ''}
                </div>
                <a href="${appUrl(`/routes/${route.id}`)}" class="block mt-2 text-sm text-primary hover:underline">View Details</a>
            </div>
        `;
    },

    getDifficultyColor(difficulty) {
        const colors = {
            easy: '#16a34a',
            moderate: '#b45309',
            hard: '#ea580c',
            expert: '#dc2626',
        };
        return colors[difficulty] || '#2563eb';
    },

    fitBounds() {
        if (this.routesLayer.getLayers().length > 0) {
            this.map.fitBounds(this.routesLayer.getBounds(), { padding: [20, 20] });
        }
    },

    renderRouteGeometry() {
        if (!this.routeGeometry) return;

        const color = this.getDifficultyColor(this.difficulty);
        L.geoJSON(this.routeGeometry, { style: { color, weight: 4, opacity: 0.9 } }).addTo(this.routesLayer);
        this.map.fitBounds(this.routesLayer.getBounds(), { padding: [20, 20] });
    },

    renderMeetingPoint() {
        if (!this.meetingPoint || !this.meetingPoint.lat || !this.meetingPoint.lng) return;

        L.marker([this.meetingPoint.lat, this.meetingPoint.lng], {
            icon: L.divIcon({
                className: 'custom-marker',
                html: '<div class="text-3xl">📍</div>',
                iconSize: [30, 30],
                iconAnchor: [15, 30],
            })
        }).bindPopup('Meeting Point: ' + (this.meetingPoint.name || '')).addTo(this.map);
    },

    selectRoute(route) {
        this.selectedRoute = route;
        this.$dispatch('route-selected', { route });
    },

    highlightSelectedRoute() {
        // Implementation for highlighting selected route
    },

    addFeatureMarker(feature) {
        if (!feature.start_lat || !feature.start_lng) return;

        const icon = this.getFeatureIcon(feature.feature_type);
        const marker = L.marker([feature.start_lat, feature.start_lng], { icon })
            .bindPopup(`<strong>${feature.feature_type}</strong><br>${feature.description || ''}`)
            .addTo(this.featuresLayer);

        return marker;
    },

    getFeatureIcon(type) {
        const icons = {
            gravel: '🪨',
            steep: '📈',
            technical: '🚵',
            scenic: '🌄',
            water: '💧',
            cafe: '☕',
            shop: '🔧',
            mtb: '🚵',
        };
        return L.divIcon({
            className: 'custom-marker',
            html: `<div class="text-2xl">${icons[type] || '📍'}</div>`,
            iconSize: [30, 30],
            iconAnchor: [15, 30],
        });
    },

    clearLayers() {
        this.routesLayer?.clearLayers();
        this.featuresLayer?.clearLayers();
    },
}));

// Elevation Chart Component
Alpine.data('elevationChart', (config = {}) => ({
    profile: config.profile ?? [],
    chart: null,

    init() {
        if (!this.$el.querySelector('canvas')) {
            this.$el.appendChild(document.createElement('canvas'));
        }
        this.$watch('profile', () => this.renderChart());
        this.renderChart();
    },

    renderChart() {
        if (!this.profile || !this.profile.length) return;

        const canvas = this.$el.querySelector('canvas') || this.$el;
        const ctx = canvas.getContext('2d');
        if (!ctx) return;

        if (this.chart) {
            this.chart.destroy();
        }

        const profile = this.profile;

        const colorForGrade = (g) => {
            if (g <= 0) return 'rgba(59, 130, 246, 0.18)';
            if (g < 4) return 'rgba(34, 197, 94, 0.25)';
            if (g < 8) return 'rgba(234, 179, 8, 0.32)';
            return 'rgba(239, 68, 68, 0.38)';
        };

        const gradeAt = (i) => {
            if (i >= profile.length - 1) return 0;
            const dElev = profile[i + 1].elevation - profile[i].elevation;
            const dDistM = (profile[i + 1].distance_km - profile[i].distance_km) * 1000;
            if (dDistM <= 0) return 0;
            return (dElev / dDistM) * 100;
        };

        const shadePlugin = {
            id: 'gradientShade',
            beforeDraw(chart) {
                const { ctx: c, chartArea } = chart;
                const meta = chart.getDatasetMeta(0);
                if (!meta || !meta.data || meta.data.length < 2) return;
                c.save();
                for (let i = 0; i < profile.length - 1; i++) {
                    const p0 = meta.data[i];
                    const p1 = meta.data[i + 1];
                    if (!p0 || !p1) continue;
                    c.beginPath();
                    c.moveTo(p0.x, p0.y);
                    c.lineTo(p1.x, p1.y);
                    c.lineTo(p1.x, chartArea.bottom);
                    c.lineTo(p0.x, chartArea.bottom);
                    c.closePath();
                    c.fillStyle = colorForGrade(gradeAt(i));
                    c.fill();
                }
                c.restore();
            },
        };

        this.chart = new Chart(ctx, {
            type: 'line',
            plugins: [shadePlugin],
            data: {
                labels: profile.map(d => d.distance_km),
                datasets: [{
                    label: 'Elevation (m)',
                    data: profile.map(d => d.elevation),
                    borderColor: '#2563eb',
                    backgroundColor: 'rgba(37, 99, 235, 0.1)',
                    fill: false,
                    tension: 0.3,
                    pointRadius: 0,
                    borderWidth: 2,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: {
                    intersect: false,
                    mode: 'index',
                },
                onHover: (event, activeElements) => {
                    if (activeElements && activeElements.length) {
                        const idx = activeElements[0].index;
                        const p = profile[idx];
                        if (p) Alpine.store('routeHover').set(p.lat, p.lng);
                    } else {
                        Alpine.store('routeHover').clear();
                    }
                },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: (ctx) => {
                                const idx = ctx.dataIndex;
                                let grad = 0;
                                if (idx > 0 && idx < profile.length) {
                                    const dElev = profile[idx].elevation - profile[idx - 1].elevation;
                                    const dDistM = (profile[idx].distance_km - profile[idx - 1].distance_km) * 1000;
                                    if (dDistM > 0) {
                                        grad = (dElev / dDistM) * 100;
                                    }
                                } else if (idx === 0 && profile.length > 1) {
                                    const dElev = profile[1].elevation - profile[0].elevation;
                                    const dDistM = (profile[1].distance_km - profile[0].distance_km) * 1000;
                                    if (dDistM > 0) {
                                        grad = (dElev / dDistM) * 100;
                                    }
                                }
                                const gradStr = grad >= 0 ? '+' + grad.toFixed(1) + '%' : grad.toFixed(1) + '%';
                                const surf = profile[idx]?.surface;
                                const surfStr = surf ? ' | Surface: ' + surf.charAt(0).toUpperCase() + surf.slice(1) : '';
                                return 'Elevation: ' + Math.round(ctx.raw) + 'm | Grade: ' + gradStr + surfStr;
                            },
                            title: ctx => 'Distance: ' + ctx[0].label + ' km',
                        },
                    },
                },
                scales: {
                    x: {
                        title: { display: true, text: 'Distance (km)' },
                        grid: { display: false },
                    },
                    y: {
                        title: { display: true, text: 'Elevation (m)' },
                        beginAtZero: false,
                    },
                },
            },
        });
    },
}));

// Ride Join Button
Alpine.data('rideJoin', (rideId = null, userId = null, status = null, rideVersion = null, options = {}) => ({
    rideId,
    userId,
    status,
    rideVersion,
    loading: false,
    startMeetingPointId: options.startMeetingPointId ?? null,
    meetingPoints: options.meetingPoints ?? [],
    multipleMeetingPoints: options.multipleMeetingPoints ?? false,

    init() {
        this.checkStatus();
    },

    async checkStatus() {
        if (!this.rideId || !this.userId) return;

        try {
            const response = await fetch(appUrl(`/rides/${this.rideId}/attendee-status`), {
                credentials: 'same-origin',
            });
            const data = await response.json();
            this.status = data.status;
            this.rideVersion = data.ride_version;
            this.startMeetingPointId = data.start_meeting_point_id ?? null;
        } catch (e) {
            console.error('Failed to check ride status', e);
        }
    },

    async join() {
        if (this.loading) return;
        this.loading = true;

        try {
            const response = await fetch(appUrl(`/rides/${this.rideId}/join`), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
                },
                body: JSON.stringify({
                    start_meeting_point_id: this.startMeetingPointId === '' ? null : this.startMeetingPointId,
                }),
            });

            if (response.ok) {
                this.status = 'confirmed';
                this.$dispatch('joined-ride', { rideId: this.rideId });
                window.location.reload();
            } else {
                let errorMessage = 'Failed to join ride';
                try {
                    const error = await response.json();
                    errorMessage = error.message || errorMessage;
                } catch {
                    errorMessage = `Server error: ${response.status} ${response.statusText}`;
                }
                alert(errorMessage);
            }
        } catch (e) {
            alert('Network error: ' + e.message);
        } finally {
            this.loading = false;
        }
    },

    async updateStartMeetingPoint() {
        if (this.loading || this.status !== 'confirmed') return;
        this.loading = true;

        try {
            const response = await fetch(appUrl(`/rides/${this.rideId}/start-meeting-point`), {
                method: 'PUT',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
                },
                body: JSON.stringify({
                    start_meeting_point_id: this.startMeetingPointId === '' ? null : this.startMeetingPointId,
                }),
            });

            if (response.ok) {
                window.location.reload();
            } else {
                let errorMessage = 'Failed to update starting meeting point';
                try {
                    const error = await response.json();
                    errorMessage = error.message || errorMessage;
                } catch {
                    errorMessage = `Server error: ${response.status} ${response.statusText}`;
                }
                alert(errorMessage);
            }
        } catch (e) {
            alert('Network error: ' + e.message);
        } finally {
            this.loading = false;
        }
    },

    async leave() {
        if (this.loading) return;
        this.loading = true;

        try {
            const response = await fetch(appUrl(`/rides/${this.rideId}/leave`), {
                method: 'DELETE',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
                },
            });

            if (response.ok) {
                this.status = null;
                this.$dispatch('left-ride', { rideId: this.rideId });
                window.location.reload();
            } else {
                let errorMessage = 'Failed to leave ride';
                try {
                    const error = await response.json();
                    errorMessage = error.message || errorMessage;
                } catch {
                    errorMessage = `Server error: ${response.status} ${response.statusText}`;
                }
                alert(errorMessage);
            }
        } catch (e) {
            alert('Network error: ' + e.message);
        } finally {
            this.loading = false;
        }
    },

    toggle() {
        if (this.status) {
            this.leave();
        } else {
            this.join();
        }
    },

    get buttonText() {
        if (this.loading) return '...';
        if (this.status === 'confirmed') return 'Leave Ride';
        if (this.status === 'tentative') return "I'm in";
        return "I'm in";
    },

    get buttonClass() {
        if (this.status === 'confirmed') return 'bg-red-600 hover:bg-red-700';
        return 'bg-primary hover:bg-primary-hover';
    },
}));

// Notification Bell
Alpine.data('notificationBell', () => ({
    open: false,
    notifications: [],
    unreadCount: 0,

    init() {
        this.fetchNotifications();
        setInterval(() => this.fetchNotifications(), 60000); // Poll every minute
    },

    async fetchNotifications() {
        try {
            const response = await fetch(appUrl('/notifications'), {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            const data = await response.json();
            this.notifications = data.notifications;
            this.unreadCount = data.unread_count;
        } catch (e) {
            console.error('Failed to fetch notifications', e);
        }
    },

    async markAsRead(notification) {
        if (notification.read_at) return;

        try {
            await fetch(appUrl(`/notifications/${notification.id}/read`), {
                method: 'POST',
                credentials: 'same-origin',
                keepalive: true,
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
                    Accept: 'application/json',
                },
            });
        } catch (e) {
            console.error('Failed to mark notification as read', e);
        }

        notification.read_at = new Date().toISOString();
        this.unreadCount = Math.max(0, this.unreadCount - 1);
    },

    async markAllAsRead() {
        try {
            await fetch(appUrl('/notifications/read-all'), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
                    Accept: 'application/json',
                },
            });
            this.notifications.forEach(n => n.read_at = new Date().toISOString());
            this.unreadCount = 0;
        } catch (e) {
            console.error('Failed to mark all as read', e);
        }
    },

    async dismiss(notification) {
        try {
            const response = await fetch(appUrl(`/notifications/${notification.id}`), {
                method: 'DELETE',
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
                    Accept: 'application/json',
                },
            });

            if (!response.ok) return;
        } catch (e) {
            console.error('Failed to dismiss notification', e);
            return;
        }

        this.notifications = this.notifications.filter(n => n.id !== notification.id);

        if (!notification.read_at) {
            this.unreadCount = Math.max(0, this.unreadCount - 1);
        }
    },

    async clearAll() {
        if (!confirm('Clear all notifications?')) return;

        try {
            const response = await fetch(appUrl('/notifications'), {
                method: 'DELETE',
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
                    Accept: 'application/json',
                },
            });

            if (!response.ok) return;
        } catch (e) {
            console.error('Failed to clear notifications', e);
            return;
        }

        this.notifications = [];
        this.unreadCount = 0;
    },

    safeUrl(url) {
        if (!url) return null;

        try {
            const parsed = new URL(url, window.location.origin);
            if (parsed.origin !== window.location.origin) return null;

            return parsed.pathname + parsed.search + parsed.hash;
        } catch {
            return null;
        }
    },

    formatTime(dateString) {
        const date = new Date(dateString);
        const now = new Date();
        const diff = Math.floor((now - date) / 1000);

        if (diff < 60) return 'Just now';
        if (diff < 3600) return `${Math.floor(diff / 60)}m ago`;
        if (diff < 86400) return `${Math.floor(diff / 3600)}h ago`;
        return date.toLocaleDateString();
    },
}));

// Haversine distance calculation
function haversineDistance(lat1, lng1, lat2, lng2) {
    const R = 6371;
    const dLat = (lat2 - lat1) * Math.PI / 180;
    const dLng = (lng2 - lng1) * Math.PI / 180;
    const a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
              Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
              Math.sin(dLng / 2) * Math.sin(dLng / 2);
    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    return R * c;
}

// Ride distance to meeting point
Alpine.data('rideDistance', (meetingPointLat = null, meetingPointLng = null, meetingPointName = '') => ({
    userLat: null,
    userLng: null,
    distanceKm: null,
    locating: false,
    error: null,

    init() {
        if (meetingPointLat && meetingPointLng) {
            this.locateUser();
        }
    },

    locateUser() {
        if (!navigator.geolocation) {
            this.error = 'Geolocation not supported';
            return;
        }
        this.locating = true;
        navigator.geolocation.getCurrentPosition(
            (position) => {
                this.userLat = position.coords.latitude;
                this.userLng = position.coords.longitude;
                this.distanceKm = haversineDistance(this.userLat, this.userLng, meetingPointLat, meetingPointLng);
                this.locating = false;
            },
            (err) => {
                this.error = err.code === 1 ? 'Location permission denied' : 'Unable to get location';
                this.locating = false;
            },
            { enableHighAccuracy: true, timeout: 10000, maximumAge: 60000 }
        );
    },

    get displayText() {
        if (this.locating) return 'Locating...';
        if (this.error) return this.error;
        if (this.distanceKm === null) return '';
        if (this.distanceKm < 1) return `${Math.round(this.distanceKm * 1000)} m to ${meetingPointName}`;
        return `${this.distanceKm.toFixed(1)} km to ${meetingPointName}`;
    },
}));

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.content || '';
}

// Route star rating
Alpine.data('routeRating', (initial = 0, url = '') => ({
    rating: Number(initial) || 0,
    loading: false,
    url,
    async submit() {
        if (!this.rating || this.loading || !this.url) return;

        this.loading = true;
        try {
            const response = await fetch(this.url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                },
                body: JSON.stringify({ rating: this.rating }),
            });

            if (response.ok) {
                window.location.reload();
                return;
            }
            alert('Failed to submit rating');
        } catch (e) {
            alert('Failed to submit rating');
        }
        this.loading = false;
    },
}));

Alpine.data('userPicker', (users = [], selected = [], name = 'invited_user_ids[]', multiple = true) => ({
    users,
    selected,
    name,
    multiple,
    search: '',
    isSelected(id) {
        return this.selected.includes(id);
    },
    toggle(id) {
        if (this.isSelected(id)) {
            this.selected = this.selected.filter((selectedId) => selectedId !== id);
        } else if (this.multiple) {
            this.selected = [...this.selected, id];
        } else {
            this.selected = [id];
        }
    },
    get filteredUsers() {
        const query = this.search.trim().toLowerCase();
        if (!query) return this.users;
        return this.users.filter((user) =>
            user.name.toLowerCase().includes(query) || user.email.toLowerCase().includes(query)
        );
    },
    get selectedUsers() {
        return this.selected
            .map((id) => this.users.find((user) => user.id === id))
            .filter((user) => user);
    },
}));

// New top-level comment form
Alpine.data('routeComments', (url = '') => ({
    content: '',
    posting: false,
    url,
    async submit() {
        if (!this.content.trim() || this.posting || !this.url) return;

        this.posting = true;
        try {
            const response = await fetch(this.url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                },
                body: JSON.stringify({ content: this.content }),
            });

            if (response.ok) {
                window.location.reload();
                return;
            }
            const payload = await response.json().catch(() => null);
            alert(payload?.message || 'Failed to post comment');
        } catch (e) {
            alert('An error occurred');
        }
        this.posting = false;
    },
}));

// Single comment (edit / delete / reply)
Alpine.data('commentItem', () => ({
    editing: false,
    replyOpen: false,
    editContent: '',
    replyContent: '',
    saving: false,
    commentId: null,
    routeId: null,
    updateUrl: null,
    deleteUrl: null,
    replyUrl: null,
    originalContent: '',

    init() {
        this.commentId = this.$el.dataset.commentId;
        this.routeId = this.$el.dataset.routeId || this.$el.dataset.rideId;
        this.updateUrl = this.$el.dataset.updateUrl || appUrl(`/comments/${this.commentId}`);
        this.deleteUrl = this.$el.dataset.deleteUrl || appUrl(`/comments/${this.commentId}`);
        this.replyUrl = this.$el.dataset.replyUrl || appUrl(`/routes/${this.routeId}/comments`);
        this.originalContent = this.$el.dataset.content || '';
        this.editContent = this.originalContent;
    },

    toggleEdit() {
        this.editing = !this.editing;
        if (this.editing) {
            this.editContent = this.originalContent;
        }
    },

    async updateComment() {
        if (this.saving) return;

        this.saving = true;
        try {
            const response = await fetch(this.updateUrl, {
                method: 'PUT',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                },
                body: JSON.stringify({ content: this.editContent }),
            });

            if (response.ok) {
                window.location.reload();
                return;
            }
            alert('Failed to update comment');
        } catch (e) {
            alert('Failed to update comment');
        }
        this.saving = false;
    },

    async deleteComment() {
        if (!confirm('Delete this comment?')) return;

        try {
            const response = await fetch(this.deleteUrl, {
                method: 'DELETE',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                },
            });

            if (response.ok) {
                window.location.reload();
            }
        } catch (e) {
            alert('Failed to delete comment');
        }
    },

    async submitReply() {
        if (!this.replyContent.trim() || this.saving) return;

        this.saving = true;
        try {
            const response = await fetch(this.replyUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                },
                body: JSON.stringify({
                    content: this.replyContent,
                    parent_id: Number(this.commentId),
                }),
            });

            if (response.ok) {
                window.location.reload();
                return;
            }
            const payload = await response.json().catch(() => null);
            alert(payload?.message || 'Failed to post reply');
        } catch (e) {
            alert('Failed to post reply');
        }
        this.saving = false;
    },
}));

// GPX Upload Preview
Alpine.data('routePreviewMap', () => ({
    map: null,
    layer: null,
    geometry: null,
    hasFitInitial: false,
    userInteracted: false,
    onNewFile: null,

    init() {
        this.map = L.map(this.$el, {
            zoomControl: true,
            scrollWheelZoom: false,
        }).setView([47.0, 8.0], 8);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
            maxZoom: 19,
        }).addTo(this.map);

        this.layer = L.featureGroup().addTo(this.map);
        this.map.on('zoomstart movestart dragstart', () => { this.userInteracted = true; });
        this.onNewFile = () => {
            this.userInteracted = false;
            this.hasFitInitial = false;
            this.render();
        };
        document.addEventListener('gpx-new-file', this.onNewFile);
        this.$watch('geometry', () => this.render());

        if (typeof ResizeObserver !== 'undefined') {
            this.resizeObserver = new ResizeObserver(() => this.queueFit());
            this.resizeObserver.observe(this.$el);
        }

        this.render();
    },

    render() {
        this.layer.clearLayers();
        let coordinates = [];
        if (this.geometry) {
            const geojson = typeof this.geometry === 'string' ? JSON.parse(this.geometry) : this.geometry;
            L.geoJSON(geojson, {
                style: { color: '#2563eb', weight: 4, opacity: 0.9 },
            }).addTo(this.layer);
            coordinates = geojson.coordinates || [];
        }
        if (coordinates.length) {
            const start = [coordinates[0][1], coordinates[0][0]];
            L.circleMarker(start, {
                radius: 8,
                color: '#fff',
                weight: 2,
                fillColor: '#16a34a',
                fillOpacity: 1,
            }).bindTooltip('Start').addTo(this.layer);
            if (coordinates.length > 1) {
                const last = coordinates[coordinates.length - 1];
                const end = [last[1], last[0]];
                L.circleMarker(end, {
                    radius: 8,
                    color: '#fff',
                    weight: 2,
                    fillColor: '#dc2626',
                    fillOpacity: 1,
                }).bindTooltip('End').addTo(this.layer);
            }
        }
        if (!this.userInteracted && !this.hasFitInitial) {
            this.queueFit();
            this.hasFitInitial = true;
        } else {
            this.map.invalidateSize();
        }
    },

    destroy() {
        document.removeEventListener('gpx-new-file', this.onNewFile);
        this.resizeObserver?.disconnect();
        this.map?.remove();
    },

    queueFit() {
        if (this.fitQueued) return;
        this.fitQueued = true;
        requestAnimationFrame(() => {
            this.fitQueued = false;
            this.fit();
        });
    },

    fit() {
        if (!this.map) return;
        if (this.$el.clientWidth === 0 || this.$el.clientHeight === 0) return;

        this.map.invalidateSize();
        if (this.geometry && this.layer.getLayers().length > 0) {
            this.map.fitBounds(this.layer.getBounds(), { padding: [20, 20] });
        }
    },
}));

Alpine.data('singleRouteMap', (config = {}) => ({
    map: null,
    routeLayer: null,
    featuresLayer: null,
    hoverMarker: null,
    geometry: config.geometry ?? null,
    difficulty: config.difficulty ?? 'moderate',
    features: config.features ?? [],
    interactive: config.interactive ?? true,

    init() {
        this.map = L.map(this.$el, this.interactive
            ? { zoomControl: true, scrollWheelZoom: false }
            : { zoomControl: false, attributionControl: false, dragging: false, doubleClickZoom: false, boxZoom: false, keyboard: false, scrollWheelZoom: false, touchZoom: false })
            .setView([47.0, 8.0], 8);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
            maxZoom: 19,
        }).addTo(this.map);

        this.routeLayer = L.featureGroup().addTo(this.map);
        this.featuresLayer = L.layerGroup().addTo(this.map);

        this.$watch('geometry', () => this.renderRoute());
        this.$watch('features', () => this.renderFeatures());
        this.$watch(() => Alpine.store('routeHover').lat, () => this.updateHoverMarker());
        this.renderRoute();
        this.renderFeatures();

        // The container may be hidden (x-cloak / x-show) while the map is
        // created, leaving Leaflet with a zero-size pane: fitBounds then
        // computes an extreme zoom and the route does not fit the tile.
        // Re-measure and re-fit once the container actually has real size.
        this.$nextTick(() => this.refreshMap());
        this.$watch('$store.viewMode.mode', () => this.refreshMap());
    },

    refreshMap(attempt = 0) {
        if (!this.map) return;
        this.map.invalidateSize();
        if (!this.routeLayer || this.routeLayer.getLayers().length === 0) return;

        const width = this.$el.offsetWidth;
        const height = this.$el.offsetHeight;
        if ((width === 0 || height === 0) && attempt < 60) {
            setTimeout(() => this.refreshMap(attempt + 1), 50);
            return;
        }
        if (width > 0 && height > 0) {
            this.map.fitBounds(this.routeLayer.getBounds(), { padding: [20, 20] });
        }
    },

    renderRoute() {
        this.routeLayer.clearLayers();
        if (!this.geometry) return;

        const geojson = typeof this.geometry === 'string' ? JSON.parse(this.geometry) : this.geometry;
        const color = this.getDifficultyColor(this.difficulty);
        L.geoJSON(geojson, {
            style: { color, weight: 4, opacity: 0.9 },
        }).addTo(this.routeLayer);

        if (this.routeLayer.getLayers().length > 0) {
            this.map.fitBounds(this.routeLayer.getBounds(), { padding: [20, 20] });
        }
    },

    renderFeatures() {
        this.featuresLayer.clearLayers();
        if (!this.features || !this.features.length) return;

        this.features.forEach((feature) => this.addFeatureMarker(feature));
    },

    updateHoverMarker() {
        const store = Alpine.store('routeHover');
        if (store.lat == null || store.lng == null) {
            if (this.hoverMarker) {
                this.map.removeLayer(this.hoverMarker);
                this.hoverMarker = null;
            }
            return;
        }
        if (!this.hoverMarker) {
            this.hoverMarker = L.circleMarker([store.lat, store.lng], {
                radius: 7,
                color: '#dc2626',
                fillColor: '#dc2626',
                fillOpacity: 0.9,
                weight: 2,
            }).addTo(this.map);
        } else {
            this.hoverMarker.setLatLng([store.lat, store.lng]);
        }
    },
    getDifficultyColor(difficulty) {
        const colors = {
            easy: '#16a34a',
            moderate: '#b45309',
            hard: '#ea580c',
            expert: '#dc2626',
        };
        return colors[difficulty] || '#2563eb';
    },

    getFeatureIcon(type) {
        const icons = {
            gravel: '🪨',
            steep: '📈',
            technical: '🚵',
            scenic: '🌄',
            water: '💧',
            cafe: '☕',
            shop: '🔧',
            mtb: '🚵',
        };
        return L.divIcon({
            className: 'custom-marker',
            html: `<div class="text-2xl">${icons[type] || '📍'}</div>`,
            iconSize: [30, 30],
            iconAnchor: [15, 30],
        });
    },

    addFeatureMarker(feature) {
        if (!feature.start_lat || !feature.start_lng) return;

        const icon = this.getFeatureIcon(feature.feature_type);
        L.marker([feature.start_lat, feature.start_lng], { icon })
            .bindPopup(`<strong>${feature.label || feature.feature_type}</strong><br>${feature.description || ''}`)
            .addTo(this.featuresLayer);
    },
}));

Alpine.data('meetingPointPicker', (config = {}) => ({
    name: config.name ?? '',
    lat: config.lat ?? null,
    lng: config.lng ?? null,
    searching: false,
    resolvingName: false,
    timezone: '',
    map: null,
    markerLayer: null,

    init() {
        this.map = L.map(this.$refs.map, {
            zoomControl: true,
            scrollWheelZoom: false,
        }).setView([47.0, 8.0], 8);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
            maxZoom: 19,
        }).addTo(this.map);

        this.markerLayer = L.layerGroup().addTo(this.map);

        this.map.on('click', (e) => this.setLocation(e.latlng.lat, e.latlng.lng));

        if (this.lat && this.lng) {
            this.setLocation(this.lat, this.lng);
        }

        window.addEventListener('meeting-point-default', (e) => {
            if (e.detail && e.detail.lat && e.detail.lng) {
                this.setLocation(e.detail.lat, e.detail.lng);
            }
        });
    },

    setLocation(lat, lng, recenter = true) {
        this.lat = lat;
        this.lng = lng;
        this.markerLayer.clearLayers();
        L.marker([lat, lng]).addTo(this.markerLayer);
        if (recenter) {
            this.map.setView([lat, lng], 15);
        }
        this.resolveName();
        this.resolveTimezone();
    },

    async resolveTimezone() {
        if (!this.lat || !this.lng) {
            this.timezone = '';
            return;
        }

        const lat = this.lat;
        const lng = this.lng;

        try {
            const response = await fetch(`https://api.open-meteo.com/v1/forecast?latitude=${lat.toFixed(4)}&longitude=${lng.toFixed(4)}&current=temperature_2m&timezone=auto&forecast_days=1`);
            const data = await response.json();

            if (this.lat !== lat || this.lng !== lng) return;

            this.timezone = data?.timezone || '';
        } catch (e) {
            console.error('Timezone lookup failed', e);
            this.timezone = '';
        }
    },

    async resolveName() {
        if (this.name || !this.lat || !this.lng) return;

        const lat = this.lat;
        const lng = this.lng;
        this.resolvingName = true;

        try {
            const response = await fetch(`https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lng}&zoom=16&addressdetails=1`);
            const data = await response.json();

            if (this.name || this.lat !== lat || this.lng !== lng) return;

            this.name = this.formatPlaceName(data);
        } catch (e) {
            console.error('Reverse geocoding failed', e);
        } finally {
            this.resolvingName = false;
        }
    },

    formatPlaceName(data) {
        if (!data) return '';

        const address = data.address || {};
        const parts = [
            data.name,
            address.amenity || address.building || address.leisure || address.tourism,
            address.road,
            address.suburb || address.neighbourhood || address.village || address.town || address.city,
        ].filter(Boolean);

        const unique = [...new Set(parts)];

        return unique.slice(0, 3).join(', ') || data.display_name || '';
    },

    async search() {
        if (!this.name) return;

        this.searching = true;
        try {
            const response = await fetch(`https://nominatim.openstreetmap.org/search?format=json&q=${encodeURIComponent(this.name)}&limit=1`);
            const results = await response.json();
            if (results.length > 0) {
                this.setLocation(parseFloat(results[0].lat), parseFloat(results[0].lon));
            }
        } catch (e) {
            console.error('Geocoding failed', e);
        } finally {
            this.searching = false;
        }
    },
}));

Alpine.data('rideMeetingPoints', (config = {}) => ({
    points: [],
    route: null,
    routeCoordinates: [], // [[lat, lng], ...]
    cumulative: [],       // cumulative km per route vertex
    routeLengthKm: 0,
    sliderKm: 0,
    activeIndex: null,
    pickerOpen: false,
    map: null,
    routeLayer: null,
    markersLayer: null,
    startMarker: null,
    geometryUrlTemplate: '',
    startTime: '',

    init() {
        const points = (config.points ?? []).map((point, index) => ({
            key: index,
            id: point.id ?? null,
            name: point.name ?? '',
            lat: point.lat ?? null,
            lng: point.lng ?? null,
            meeting_time: point.meeting_time ?? '',
            distanceKm: 0,
        }));
        this.points = points;
        this.route = config.route ?? null;
        this.geometryUrlTemplate = config.geometryUrlTemplate ?? '';
        this.startTime = this.readStartTime();

        const startInput = this.findStartInput();
        if (startInput) {
            startInput.addEventListener('input', () => { this.startTime = this.readStartTime(); });
            startInput.addEventListener('change', () => { this.startTime = this.readStartTime(); });
        }

        if (this.route) {
            this.loadRouteCoordinates(this.route);
        }

        window.addEventListener('default-route-changed', this.onDefaultRouteChanged.bind(this));
    },

    readStartTime() {
        const input = this.findStartInput();
        if (! input || ! input.value) return '';
        const match = input.value.match(/T(\d{2}:\d{2})/);
        return match ? match[1] : '';
    },

    findStartInput() {
        return this.$el.closest('form')?.querySelector('input[name="ride_date"]');
    },

    defaultTime() {
        if (! this.startTime) return '';
        const [hours, minutes] = this.startTime.split(':').map(Number);
        let total = hours * 60 + minutes + 30;
        if (total >= 24 * 60) total = 23 * 60 + 59;
        const h = Math.floor(total / 60).toString().padStart(2, '0');
        const m = (total % 60).toString().padStart(2, '0');
        return `${h}:${m}`;
    },

    onDefaultRouteChanged(event) {
        const detail = event?.detail ?? {};
        const route = detail?.route ?? null;
        if (! route || route.id === this.route?.id) return;
        this.loadRouteCoordinates({ id: route.id, coordinates: null });
    },

    async loadRouteCoordinates(route) {
        if (! route) {
            this.route = null;
            this.routeCoordinates = [];
            this.cumulative = [];
            this.routeLengthKm = 0;
            this.activeIndex = null;
            this.sliderKm = 0;
            this.pickerOpen = false;
            this.clearMap();
            return;
        }

        this.route = route;

        const coordinates = route.coordinates && route.coordinates.length
            ? route.coordinates
            : await this.fetchRouteGeometry(route.id);

        this.route = { ...this.route, coordinates };
        this.buildRoute(coordinates);
        this.reprojectSavedPoints();

        if (this.pickerOpen) {
            await this.$nextTick();
            this.initMap();
            this.renderRoute();
            this.syncMapMarkers();
            this.invalidateSize();
        }
    },

    async fetchRouteGeometry(routeId) {
        const url = this.geometryUrlTemplate.replace('__ID__', routeId);
        try {
            const response = await fetch(url);
            const data = await response.json();
            return data.coordinates ?? [];
        } catch (e) {
            console.error('Failed to load route geometry', e);
            return [];
        }
    },

    buildRoute(coordinates) {
        // Accepts GeoJSON [lng, lat] or [lat, lng]; normalise to [lat, lng].
        const points = coordinates.map((c) => [c[1], c[0]]);
        this.routeCoordinates = points;

        this.cumulative = [0];
        for (let i = 1; i < points.length; i++) {
            this.cumulative.push(this.cumulative[i - 1] + haversineDistance(points[i - 1][0], points[i - 1][1], points[i][0], points[i][1]));
        }

        this.routeLengthKm = this.cumulative[this.cumulative.length - 1] || 0;
        if (this.sliderKm > this.routeLengthKm) this.sliderKm = this.routeLengthKm;
    },

    reprojectSavedPoints() {
        this.points.forEach((point) => {
            if (point.lat == null || point.lng == null) return;
            point.distanceKm = this.nearestDistanceKm(point.lat, point.lng);
        });
        if (this.activeIndex !== null && this.points[this.activeIndex]) {
            this.sliderKm = this.points[this.activeIndex].distanceKm;
        }
    },

    nearestDistanceKm(lat, lng) {
        if (! this.routeCoordinates.length) return 0;
        let bestDistance = 0;
        let bestKm = 0;

        for (let i = 0; i < this.routeCoordinates.length - 1; i++) {
            const a = this.routeCoordinates[i];
            const b = this.routeCoordinates[i + 1];
            const segmentKm = this.cumulative[i + 1] - this.cumulative[i];
            if (segmentKm <= 0) continue;

            // Project (lat, lng) onto segment a->b using a local equirectangular approximation.
            const ax = a[1] * Math.cos(a[0] * Math.PI / 180);
            const ay = a[0];
            const bx = b[1] * Math.cos(b[0] * Math.PI / 180);
            const by = b[0];
            const px = lng * Math.cos(lat * Math.PI / 180);
            const py = lat;

            const abx = bx - ax;
            const aby = by - ay;
            const apx = px - ax;
            const apy = py - ay;
            const abLen2 = abx * abx + aby * aby;
            let t = abLen2 === 0 ? 0 : Math.max(0, Math.min(1, (apx * abx + apy * aby) / abLen2));

            const projLat = a[0] + t * (b[0] - a[0]);
            const projLng = a[1] + t * (b[1] - a[1]);
            const dist = haversineDistance(lat, lng, projLat, projLng);

            if (i === 0 || dist < bestDistance) {
                bestDistance = dist;
                bestKm = this.cumulative[i] + t * segmentKm;
            }
        }

        return bestKm;
    },

    pointAtDistance(km) {
        if (! this.routeCoordinates.length) return null;
        km = Math.max(0, Math.min(km, this.routeLengthKm));

        for (let i = 0; i < this.cumulative.length - 1; i++) {
            const startKm = this.cumulative[i];
            const endKm = this.cumulative[i + 1];
            if (km >= startKm && km <= endKm) {
                const segmentKm = endKm - startKm;
                const t = segmentKm === 0 ? 0 : (km - startKm) / segmentKm;
                return [
                    this.routeCoordinates[i][0] + t * (this.routeCoordinates[i + 1][0] - this.routeCoordinates[i][0]),
                    this.routeCoordinates[i][1] + t * (this.routeCoordinates[i + 1][1] - this.routeCoordinates[i][1]),
                ];
            }
        }

        return [...this.routeCoordinates[this.routeCoordinates.length - 1]];
    },

    async addPoint() {
        if (! this.route || ! this.routeCoordinates.length) return;

        const point = {
            key: crypto.randomUUID?.() ?? Date.now(),
            id: null,
            name: '',
            lat: null,
            lng: null,
            meeting_time: this.defaultTime(),
            distanceKm: this.sliderKm || 0,
        };

        const [lat, lng] = this.pointAtDistance(point.distanceKm);
        point.lat = lat;
        point.lng = lng;

        this.points.push(point);
        this.activeIndex = this.points.length - 1;
        this.sliderKm = point.distanceKm;

        // Reveal selector map/slider only after the user clicks +.
        this.pickerOpen = true;
        await this.$nextTick();   // wait for x-if to create the map element
        this.initMap();
        this.renderRoute();
        this.syncMapMarkers();
        this.invalidateSize();
    },

    removePoint(index) {
        this.points.splice(index, 1);

        if (this.activeIndex === index) {
            this.activeIndex = this.points.length ? Math.min(index, this.points.length - 1) : null;
            this.sliderKm = this.activeIndex !== null ? (this.points[this.activeIndex].distanceKm ?? 0) : 0;
        } else if (this.activeIndex !== null && index < this.activeIndex) {
            this.activeIndex--;
        }

        if (this.points.length === 0) {
            // No additional points left; hide/close the selector map.
            this.pickerOpen = false;
            this.activeIndex = null;
            this.sliderKm = 0;
            this.clearMap();   // safe before x-if removes the element
            return;
        }

        this.syncMapMarkers();
    },

    selectPoint(index) {
        if (index < 0 || index >= this.points.length) return;
        this.activeIndex = index;
        const point = this.points[index];
        this.sliderKm = point.distanceKm ?? 0;
        this.syncMapMarkers();
    },

    onSlider() {
        if (this.activeIndex === null || ! this.routeCoordinates.length) return;
        const point = this.points[this.activeIndex];
        const [lat, lng] = this.pointAtDistance(this.sliderKm);
        point.lat = lat;
        point.lng = lng;
        point.distanceKm = this.sliderKm;
        this.syncMapMarkers();
    },

    initMap() {
        if (this.map || ! this.routeCoordinates.length || ! this.pickerOpen) return;
        if (! this.$refs.map) return;

        this.map = L.map(this.$refs.map, {
            zoomControl: true,
            scrollWheelZoom: false,
        }).setView([47.0, 8.0], 8);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
            maxZoom: 19,
        }).addTo(this.map);

        this.routeLayer = L.featureGroup().addTo(this.map);
        this.markersLayer = L.layerGroup().addTo(this.map);

        if (config.start) {
            this.startMarker = L.circleMarker([config.start.lat, config.start.lng], {
                radius: 7,
                color: '#16a34a',
                fillColor: '#16a34a',
                fillOpacity: 1,
                weight: 2,
            }).addTo(this.markersLayer).bindTooltip('Ride start');
        }

        this.renderRoute();
        this.syncMapMarkers();
    },

    renderRoute() {
        if (! this.map || ! this.routeLayer) return;

        this.routeLayer.clearLayers();

        const latLngs = this.routeCoordinates.map((c) => [c[0], c[1]]);
        const routeLine = L.polyline(latLngs, { color: '#2563eb', weight: 4, opacity: 0.9 }).addTo(this.routeLayer);

        this.fitBounds(routeLine.getBounds());
    },

    fitBounds(bounds = null) {
        if (! this.map) return;
        const target = bounds || (this.routeLayer && this.routeLayer.getLayers().length ? this.routeLayer.getBounds() : null);
        if (target) this.map.fitBounds(target, { padding: [20, 20] });
    },

    invalidateSize() {
        if (! this.map) return;
        this.map.invalidateSize();
        this.fitBounds();
    },

    clearMap() {
        if (this.map) {
            this.map.remove();
            this.map = null;
        }
        this.routeLayer = null;
        this.markersLayer = null;
        this.startMarker = null;
    },

    syncMapMarkers() {
        if (! this.map || ! this.markersLayer) return;

        this.markersLayer.clearLayers();

        if (this.startMarker) {
            this.startMarker.addTo(this.markersLayer);
        }

        this.points.forEach((point, index) => {
            if (point.lat == null || point.lng == null) return;

            const isActive = index === this.activeIndex;
            const marker = L.marker([point.lat, point.lng], {
                icon: L.divIcon({
                    className: 'custom-marker',
                    html: `<div class="${isActive ? 'text-red-600' : 'text-primary'} text-2xl font-bold">${index + 1}</div>`,
                    iconSize: [24, 24],
                    iconAnchor: [12, 12],
                })
            }).bindPopup(`<strong>Meeting point ${index + 1}</strong><br>${point.name || 'No name'}<br>${point.meeting_time || 'No time'}`);

            if (isActive) {
                marker.openPopup();
            }

            marker.addTo(this.markersLayer);
        });

        if (this.activeIndex !== null) {
            const point = this.points[this.activeIndex];
            if (point.lat != null && point.lng != null) {
                this.map.setView([point.lat, point.lng], 15, { animate: false });
            }
        } else {
            this.fitBounds();
        }
    },

    destroy() {
        window.removeEventListener('default-route-changed', this.onDefaultRouteChanged.bind(this));
        this.clearMap();
    },
}));

Alpine.data('routeMultiSelect', (routes = [], preselected = []) => ({
    routes,
    selected: [],
    search: '',

    init() {
        const available = new Set(this.routes.map((r) => r.id));
        this.selected = (preselected || []).filter((id) => available.has(id));
    },

    get filteredRoutes() {
        const term = this.search.trim().toLowerCase();
        if (!term) return this.routes;
        return this.routes.filter((r) => r.name.toLowerCase().includes(term));
    },

    routeById(id) {
        return this.routes.find((r) => r.id === id) || null;
    },

    isSelected(id) {
        return this.selected.includes(id);
    },

    toggle(id) {
        const index = this.selected.indexOf(id);
        if (index === -1) {
            this.selected.push(id);
        } else {
            this.selected.splice(index, 1);
        }
        this.dispatchMeetingPoint();
    },

    remove(id) {
        const index = this.selected.indexOf(id);
        if (index !== -1) {
            this.selected.splice(index, 1);
        }
        this.dispatchMeetingPoint();
    },

    move(id, direction) {
        const index = this.selected.indexOf(id);
        const target = index + direction;
        if (index === -1 || target < 0 || target >= this.selected.length) return;
        this.selected.splice(target, 0, this.selected.splice(index, 1)[0]);
        this.dispatchMeetingPoint();
    },

    dispatchMeetingPoint() {
        const first = this.routeById(this.selected[0]);
        this.$dispatch('default-route-changed', { route: first ? { id: first.id, name: first.name } : null });
        if (!first) return;
        const lat = parseFloat(first.start_lat);
        const lng = parseFloat(first.start_lng);
        if (lat && lng) {
            this.$dispatch('meeting-point-default', { lat, lng });
        }
    },
}));

Alpine.data('rideVote', (rideId = null, myVote = null) => ({
    rideId,
    vote: myVote,
    loading: false,

    async cast(routeId) {
        if (this.loading) return;
        this.loading = true;

        try {
            const response = await fetch(appUrl(`/rides/${this.rideId}/vote`), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
                },
                body: JSON.stringify({ route_id: routeId }),
            });

            if (response.ok) {
                this.vote = routeId;
                window.location.reload();
            } else {
                let message = 'Failed to save vote';
                try {
                    const error = await response.json();
                    message = error.message || message;
                } catch {
                    message = `Server error: ${response.status} ${response.statusText}`;
                }
                alert(message);
            }
        } catch (e) {
            alert('Network error: ' + e.message);
        } finally {
            this.loading = false;
        }
    },
}));

Alpine.data('gpxUpload', () => ({
    file: null,
    preview: null,
    parsing: false,
    error: null,
    customFeature: '',
    customFeatures: [],
    startCrop: 0,
    endCrop: 0,
    fullPoints: [],
    fullGeometry: null,

    init() {
        this.$nextTick(() => {
            this.consumeSharedFile();
        });
    },

    async consumeSharedFile() {
        const params = new URLSearchParams(window.location.search);
        if (params.get('shared') !== 'gpx') return;

        params.delete('shared');
        const nextQuery = params.toString();
        const cleanUrl = `${window.location.pathname}${nextQuery ? `?${nextQuery}` : ''}${window.location.hash}`;
        window.history.replaceState({}, '', cleanUrl);

        if (!('caches' in window)) return;

        try {
            const cache = await caches.open('route-connect-share-target');
            const key = new URL(`${appBaseUrl}/__share-target/shared-gpx`, window.location.origin).toString();
            const response = await cache.match(key);
            if (!response) return;

            await cache.delete(key);

            const blob = await response.blob();
            const nameHeader = response.headers.get('X-Share-Filename');
            let fileName = nameHeader ? decodeURIComponent(nameHeader) : 'shared.gpx';
            if (!fileName.toLowerCase().endsWith('.gpx')) {
                fileName = `${fileName.replace(/\.[^.]+$/, '') || 'shared'}.gpx`;
            }
            const sharedFile = new File([blob], fileName, { type: blob.type || 'application/gpx+xml' });

            await this.parseFile(sharedFile);
        } catch (e) {
            console.error('Failed to load shared GPX file:', e);
            this.error = 'Could not load the shared GPX file. Please upload it manually.';
        }
    },

    syncFileInput(file) {
        if (!this.$refs.fileInput) return;

        try {
            const dataTransfer = new DataTransfer();
            dataTransfer.items.add(file);
            this.$refs.fileInput.files = dataTransfer.files;
        } catch (e) {
            // Programmatic file assignment is unavailable; manual selection still works.
        }
    },

    handleFile(event) {
        const file = event.target.files[0];
        if (file) this.parseFile(file);
    },

    handleDrop(event) {
        const file = event.dataTransfer?.files?.[0];
        if (file) this.parseFile(file);
    },

    async parseFile(file) {
        if (!file.name.endsWith('.gpx')) {
            this.error = 'Please select a GPX file';
            return;
        }

        this.file = file;
        this.syncFileInput(file);
        this.error = null;
        this.parsing = true;

        try {
            const formData = new FormData();
            formData.append('gpx_file', file);

            const response = await fetch(appUrl('/api/routes/parse-gpx'), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-TOKEN': csrfToken(),
                },
                body: formData,
            });

            if (response.ok) {
                this.preview = await response.json();
                this.fullGeometry = this.preview.geometry;
                this.fullPoints = [];
                const tracks = (this.preview.gpx_data && this.preview.gpx_data.tracks) || [];
                tracks.forEach((track) => (track.segments || []).forEach((segment) => segment.forEach((point) => {
                    this.fullPoints.push([point[0], point[1], point[2] || 0]);
                })));
                this.startCrop = 0;
                this.endCrop = 0;
                this.recompute();
                this.$nextTick(() => {
                    this.$dispatch('gpx-parsed', { preview: this.preview });
                    document.dispatchEvent(new CustomEvent('gpx-new-file'));
                });
            } else {
                const error = await response.json();
                this.error = error.message || 'Failed to parse GPX';
            }
        } catch (e) {
            this.error = 'An error occurred while parsing';
        } finally {
            this.parsing = false;
        }
    },

    recompute() {
        if (!this.preview || !this.fullPoints.length) return;

        const n = this.fullPoints.length;
        if (n <= 2) return;

        let startIndex = Math.round(n * this.startCrop / 100);
        let endIndex = Math.round(n * this.endCrop / 100);

        if (n - startIndex - endIndex < 2) {
            endIndex = n - startIndex - 2;
        }
        if (endIndex < 0) return;

        const cropped = this.fullPoints.slice(startIndex, n - endIndex);

        const distance = this.calcDistance(cropped);
        const gain = this.calcElevationGain(cropped);

        this.preview = {
            ...this.preview,
            distance_km: Math.round(distance * 100) / 100,
            elevation_gain_m: gain,
            estimated_time_min: this.calcEstTime(distance, gain),
            difficulty: this.calcDifficulty(distance, gain),
            geometry: {
                type: 'LineString',
                coordinates: cropped.map((point) => [point[0], point[1]]),
            },
        };
    },

    calcDistance(points) {
        let total = 0;
        for (let i = 1; i < points.length; i++) {
            total += this.haversineKm(points[i - 1][1], points[i - 1][0], points[i][1], points[i][0]);
        }
        return total;
    },

    calcElevationGain(points) {
        let gain = 0;
        for (let i = 1; i < points.length; i++) {
            const diff = points[i][2] - points[i - 1][2];
            if (diff > 0) gain += diff;
        }
        return Math.round(gain);
    },

    calcEstTime(distanceKm, gainM) {
        return Math.round((distanceKm / 23 + gainM / 1200) * 60);
    },

    calcDifficulty(distanceKm, gainM) {
        const score = distanceKm / 10 + gainM / 200;
        if (score < 3) return 'easy';
        if (score < 6) return 'moderate';
        if (score < 10) return 'hard';
        return 'expert';
    },
    formatDuration(min) {
        if (!min || min < 0) return '—';
        if (min < 60) return min + ' min';
        const h = Math.floor(min / 60);
        const m = min % 60;
        if (m === 0) return h + 'h';
        return h + 'h ' + m + 'm';
    },


    haversineKm(lat1, lon1, lat2, lon2) {
        const R = 6371;
        const dLat = (lat2 - lat1) * Math.PI / 180;
        const dLon = (lon2 - lon1) * Math.PI / 180;
        const a = Math.sin(dLat / 2) ** 2
            + Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) * Math.sin(dLon / 2) ** 2;
        return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    },

    resetTrim() {
        this.startCrop = 0;
        this.endCrop = 0;
        this.recompute();
    },

    setTrimStart() {
        this.startCrop = Math.max(0, Math.min(90, Math.round(this.startCrop)));
        if (this.startCrop + this.endCrop > 90) {
            this.endCrop = 90 - this.startCrop;
        }
        this.recompute();
    },

    setTrimEnd() {
        this.endCrop = Math.max(0, Math.min(90, Math.round(this.endCrop)));
        if (this.startCrop + this.endCrop > 90) {
            this.startCrop = 90 - this.endCrop;
        }
        this.recompute();
    },

    clear() {
        this.file = null;
        this.preview = null;
        this.error = null;
        this.customFeatures = [];
        this.customFeature = '';
        this.startCrop = 0;
        this.endCrop = 0;
        this.fullPoints = [];
        this.fullGeometry = null;
        this.$refs.fileInput.value = '';
    },

    addCustomFeature() {
        const value = this.customFeature.trim();
        if (!value) return;

        if (!this.customFeatures.includes(value)) {
            this.customFeatures.push(value);
        }
this.customFeature = '';
    },
}));

Alpine.store('viewMode', {
    mode: 'card',
    init() {
        const serverMode = document.querySelector('meta[name="route-view-mode"]')?.content;

        if (serverMode === 'card' || serverMode === 'list') {
            this.mode = serverMode;
            return;
        }

        const cookieMatch = document.cookie.match(/routes_view_mode=([^;]+)/);
        this.mode = cookieMatch ? cookieMatch[1] : 'card';
    },
    set(mode) {
        this.mode = mode;
        document.cookie = `routes_view_mode=${mode};path=/;max-age=31536000;SameSite=Lax`;

        if (isAuthenticated()) {
            fetch(appUrl('/preferences/route-view-mode'), {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                },
                body: JSON.stringify({ view_mode: mode }),
                keepalive: true,
            }).catch(() => {});
        }
    },
});

Alpine.store('theme', {
    mode: 'system',
    init() {
        const serverTheme = document.querySelector('meta[name="user-theme"]')?.content;
        if (serverTheme === 'light' || serverTheme === 'dark' || serverTheme === 'system') {
            this.mode = serverTheme;
            return;
        }
        try { this.mode = localStorage.getItem('theme') || 'system'; } catch (e) { this.mode = 'system'; }
    },
    apply() {
        const dark = this.mode === 'dark' || (this.mode === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
        document.documentElement.classList.toggle('dark', dark);
    },
    set(mode) {
        this.mode = mode;
        this.apply();
        if (!isAuthenticated()) {
            try { localStorage.setItem('theme', mode); } catch (e) {}
            return;
        }
        fetch(appUrl('/preferences/theme'), {
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
            },
            body: JSON.stringify({ theme: mode }),
            keepalive: true,
        }).catch(() => {});
    },
});

Alpine.store('theme').init();
Alpine.store('theme').apply();
window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
    if (Alpine.store('theme').mode === 'system') Alpine.store('theme').apply();
});

Alpine.store('routeHover', {
    lat: null,
    lng: null,
    set(lat, lng) { this.lat = lat; this.lng = lng; },
    clear() { this.lat = null; this.lng = null; },
});

Alpine.store('pwaInstall', {
    deferredPrompt: null,
    canInstall: false,
    isInstalled: false,
    isIOS: false,
    isIOSSafari: false,
    showHelp: false,
    dismissed: false,

    init() {
        const standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
        this.isInstalled = standalone;
        const ua = window.navigator.userAgent || '';
        this.isIOS = /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        const isSafari = /Safari/i.test(ua) && !/CriOS|FxiOS|EdgiOS|Chrome|Android/i.test(ua);
        this.isIOSSafari = this.isIOS && isSafari;
        this.dismissed = this.wasDismissed();
        if (this.isInstalled || this.dismissed) {
            this.canInstall = false;
            this.deferredPrompt = null;
        }
    },

    capturePrompt(event) {
        event.preventDefault();
        this.deferredPrompt = event;
        this.canInstall = !this.isInstalled && !this.wasDismissed();
    },

    markInstalled() {
        this.isInstalled = true;
        this.canInstall = false;
        this.deferredPrompt = null;
        this.showHelp = false;
    },

    wasDismissed() {
        try {
            const until = Number(localStorage.getItem('pwa-install-dismissed-until') || 0);
            return until > Date.now();
        } catch {
            return false;
        }
    },

    get available() {
        if (this.isInstalled) return false;
        if (this.canInstall) return true;
        return this.isIOSSafari && !this.wasDismissed();
    },

    async install() {
        if (this.isInstalled) return;

        if (this.deferredPrompt) {
            const prompt = this.deferredPrompt;
            this.deferredPrompt = null;
            this.canInstall = false;
            prompt.prompt();
            try {
                await prompt.userChoice;
            } catch {
                // Ignore; appinstalled event will handle success.
            }
            return;
        }

        if (this.isIOSSafari) {
            this.showHelp = true;
        }
    },

    closeHelp() {
        this.showHelp = false;
    },

    dismiss() {
        this.showHelp = false;
        this.canInstall = false;
        try {
            const days = 7;
            localStorage.setItem('pwa-install-dismissed-until', String(Date.now() + (days * 24 * 60 * 60 * 1000)));
        } catch {
            // Ignore storage errors.
        }
        this.dismissed = true;
    },
});

Alpine.store('pwaInstall').init();

window.addEventListener('beforeinstallprompt', (event) => Alpine.store('pwaInstall').capturePrompt(event));
window.addEventListener('appinstalled', () => Alpine.store('pwaInstall').markInstalled());
window.matchMedia('(display-mode: standalone)').addEventListener?.('change', (event) => {
    if (event.matches) Alpine.store('pwaInstall').markInstalled();
});

Alpine.data('pushNotificationSettings', (initialEnabled = false) => ({
    pushEnabled: !!initialEnabled,
    supported: false,
    permission: 'default',
    subscribed: false,
    busy: false,
    error: '',
    statusMessage: 'Checking browser support...',

    init() {
        this.supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
        this.permission = this.supported ? Notification.permission : 'unsupported';
        this.refreshStatus();
    },

    get buttonLabel() {
        if (this.busy) return 'Working...';
        if (!this.supported) return 'Not supported';
        if (this.permission === 'denied') return 'Blocked';
        return this.subscribed ? 'Disable on this device' : 'Enable on this device';
    },

    async getRegistration() {
        const registration = await navigator.serviceWorker.getRegistration();
        if (!registration) {
            throw new Error('Service worker is not registered. Push works in production builds over HTTPS.');
        }
        return navigator.serviceWorker.ready;
    },

    async refreshStatus() {
        if (!this.supported) {
            this.statusMessage = 'Push notifications are not supported by this browser.';
            return;
        }

        if (this.permission === 'denied') {
            this.statusMessage = 'Notifications are blocked in your browser settings.';
            return;
        }

        try {
            const registration = await navigator.serviceWorker.getRegistration();
            if (!registration) {
                this.statusMessage = 'Service worker not registered yet. Push works in production builds over HTTPS.';
                return;
            }
            const ready = await navigator.serviceWorker.ready;
            const subscription = await ready.pushManager.getSubscription();
            this.subscribed = !!subscription;
            if (this.subscribed && subscription) {
                await this.syncSubscription(subscription);
            }
            this.statusMessage = this.subscribed
                ? 'This device is subscribed to push notifications.'
                : 'This device is not subscribed yet.';
        } catch (e) {
            this.statusMessage = 'Service worker is not ready yet. Push works after the app is built and loaded over HTTPS.';
        }
    },

    async toggleDevice() {
        if (this.busy || !this.supported || this.permission === 'denied') return;
        this.error = '';
        this.busy = true;
        try {
            if (this.subscribed) {
                await this.unsubscribeDevice();
            } else {
                await this.subscribeDevice();
            }
        } catch (e) {
            this.error = e?.message || 'Failed to update push subscription.';
        } finally {
            this.busy = false;
            await this.refreshStatus();
        }
    },

    subscriptionPayload(subscription) {
        const payload = subscription.toJSON();
        if (!payload.contentEncoding) {
            const supported = (typeof PushManager !== 'undefined' && PushManager.supportedContentEncodings) || [];
            payload.contentEncoding = supported.includes('aes128gcm') ? 'aes128gcm'
                : (supported.includes('aesgcm') ? 'aesgcm' : 'aes128gcm');
        }
        return payload;
    },

    async syncSubscription(subscription) {
        try {
            await fetch(appUrl('/push-subscriptions'), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                },
                body: JSON.stringify(this.subscriptionPayload(subscription)),
            });
        } catch {
            // Best-effort sync.
        }
    },

    async subscribeDevice() {
        const permission = await Notification.requestPermission();
        this.permission = permission;
        if (permission !== 'granted') {
            throw new Error('Browser notification permission was not granted.');
        }

        const keyResponse = await fetch(appUrl('/push/vapid-public-key'), {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
        });
        const keyData = await keyResponse.json();
        if (!keyResponse.ok || !keyData.enabled || !keyData.public_key) {
            throw new Error('Push notifications are not configured on the server.');
        }

        const registration = await this.getRegistration();
        let subscription = await registration.pushManager.getSubscription();
        if (!subscription) {
            subscription = await registration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: this.base64UrlToUint8Array(keyData.public_key),
            });
        }

        const response = await fetch(appUrl('/push-subscriptions'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
            },
            body: JSON.stringify(this.subscriptionPayload(subscription)),
        });

        if (!response.ok) {
            throw new Error('Failed to save push subscription.');
        }

        this.subscribed = true;
    },

    async unsubscribeDevice() {
        const registration = await this.getRegistration();
        const subscription = await registration.pushManager.getSubscription();
        if (!subscription) {
            this.subscribed = false;
            return;
        }

        const endpoint = subscription.endpoint;
        await subscription.unsubscribe();

        await fetch(appUrl('/push-subscriptions'), {
            method: 'DELETE',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
            },
            body: JSON.stringify({ endpoint }),
        });

        this.subscribed = false;
    },

    base64UrlToUint8Array(base64String) {
        const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
        const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
        const raw = atob(base64);
        const output = new Uint8Array(raw.length);
        for (let i = 0; i < raw.length; i += 1) {
            output[i] = raw.charCodeAt(i);
        }
        return output;
    },
}));

Alpine.data('shareLink', (payload = {}) => ({
    title: payload.title || '',
    text: payload.text || '',
    url: payload.url || '',
    label: payload.label || 'Share',
    copied: false,
    busy: false,
    isPwa: false,

    init() {
        this.isPwa = this.detectPwa();
    },

    detectPwa() {
        if (typeof window === 'undefined') return false;

        const modes = ['standalone', 'fullscreen', 'minimal-ui'];
        if (window.matchMedia && modes.some((mode) => window.matchMedia(`(display-mode: ${mode})`).matches)) {
            return true;
        }

        if (window.navigator && window.navigator.standalone === true) {
            return true;
        }

        return false;
    },

    async share() {
        if (this.busy || !this.url) return;
        this.busy = true;

        try {
            if (navigator.share) {
                try {
                    const data = { title: this.title, url: this.url };
                    if (this.text) data.text = this.text;
                    await navigator.share(data);
                    return;
                } catch (error) {
                    if (error && error.name === 'AbortError') {
                        return;
                    }
                    // Fall through to clipboard copy on non-abort errors.
                }
            }

            const copied = await this.copyToClipboard(this.url);
            if (copied) {
                this.copied = true;
                setTimeout(() => {
                    this.copied = false;
                }, 2000);
            }
        } finally {
            this.busy = false;
        }
    },

    async copyToClipboard(value) {
        if (navigator.clipboard && window.isSecureContext) {
            try {
                await navigator.clipboard.writeText(value);
                return true;
            } catch (_) {
                // Fall through to legacy copy.
            }
        }

        const textarea = document.createElement('textarea');
        textarea.value = value;
        textarea.setAttribute('readonly', '');
        textarea.style.position = 'fixed';
        textarea.style.left = '-9999px';
        textarea.style.opacity = '0';
        document.body.appendChild(textarea);
        textarea.select();
        textarea.setSelectionRange(0, value.length);

        let ok = false;
        try {
            ok = document.execCommand('copy');
        } catch (_) {
            ok = false;
        }

        document.body.removeChild(textarea);
        return ok;
    },
}));

Alpine.data('calendarShare', (url, filename, title) => ({
    url,
    filename,
    title,
    sharing: false,

    shareFileType() {
        if (typeof navigator === 'undefined' || !navigator.share || !navigator.canShare) {
            return null;
        }

        const types = ['text/calendar', 'application/octet-stream'];
        for (const type of types) {
            try {
                const probe = new File(['BEGIN:VCALENDAR'], 'probe.ics', { type });
                if (navigator.canShare({ files: [probe] })) {
                    return type;
                }
            } catch (_) {
                // Try next type.
            }
        }

        return null;
    },

    async shareOrDownload() {
        if (this.sharing) return;

        const fileType = this.shareFileType();
        if (!fileType) {
            window.location.assign(this.url);
            return;
        }

        this.sharing = true;
        try {
            const response = await fetch(this.url, { credentials: 'same-origin' });
            if (!response.ok) {
                window.location.assign(this.url);
                return;
            }

            const blob = await response.blob();
            const safeName = String(this.filename || 'ride.ics')
                .replace(/[^a-zA-Z0-9._\- ]+/g, '_')
                .replace(/\s+/g, ' ')
                .trim() || 'ride.ics';
            const file = new File([blob], safeName, { type: fileType });

            if (navigator.canShare({ files: [file] })) {
                await navigator.share({
                    files: [file],
                    title: this.title || safeName,
                });
                return;
            }

            window.location.assign(this.url);
        } catch (error) {
            if (error && error.name === 'AbortError') {
                return;
            }
            window.location.assign(this.url);
        } finally {
            this.sharing = false;
        }
    },
}));

Alpine.data('gpxShare', (downloadUrl, filename) => ({
    downloadUrl,
    filename,
    canShareFiles: false,
    sharing: false,
    ready: false,
    file: null,
    isPwa: false,
    error: '',

    init() {
        // GPX file sharing is currently disabled on Android/Chromium PWAs because
        // Chromium's Web Share allowlist does not permit .gpx (application/gpx+xml).
        // canShare() may return true, but share() fails with NotAllowedError.
        // Limit to Apple/WebKit platforms (which hand files to the OS share sheet)
        // until Chromium permits GPX. See: https://crbug.com/ (file-type allowlist)
        // and chromium src FILE_TYPES.md / ShareServiceImpl.java.
        const ua = navigator.userAgent || '';
        const isAppleMobile = /iPad|iPhone|iPod/.test(ua)
            || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1); // iPadOS
        const isMacSafari = /Macintosh/.test(ua) && /Safari/.test(ua) && !/(Chrome|Chromium|Edg|OPR|Firefox)\//.test(ua);
        if (!isAppleMobile && !isMacSafari) {
            return;
        }

        this.isPwa = this.detectPwa();
        this.canShareFiles = this.detectFileShareSupport();

        if (!this.isPwa || !this.canShareFiles) {
            return;
        }

        this.loadFile();
    },

    detectPwa() {
        if (typeof window === 'undefined') return false;

        const modes = ['standalone', 'fullscreen', 'minimal-ui'];
        if (window.matchMedia && modes.some((mode) => window.matchMedia(`(display-mode: ${mode})`).matches)) {
            return true;
        }

        return !!(window.navigator && window.navigator.standalone === true);
    },

    detectFileShareSupport() {
        try {
            const probe = new File(['gpx'], 'probe.gpx', { type: 'application/gpx+xml' });
            return !!(navigator.canShare && navigator.canShare({ files: [probe] }));
        } catch (_) {
            return false;
        }
    },

    async loadFile() {
        try {
            const response = await fetch(this.downloadUrl, { credentials: 'same-origin' });
            if (!response.ok) {
                console.warn('GPX preload failed', { url: this.downloadUrl, status: response.status });
                return;
            }

            const blob = await response.blob();
            const safeName = String(this.filename || 'route.gpx')
                .replace(/[^a-zA-Z0-9._\- ]+/g, '_')
                .replace(/\s+/g, ' ')
                .trim() || 'route.gpx';
            const file = new File([blob], safeName, { type: 'application/gpx+xml' });

            if (navigator.canShare && navigator.canShare({ files: [file] })) {
                this.file = file;
                this.ready = true;
                console.info('GPX ready for sharing', {
                    url: this.downloadUrl,
                    name: file.name,
                    size: file.size,
                    type: file.type,
                    secureContext: window.isSecureContext,
                });
            } else {
                console.warn('GPX downloaded but file sharing is not supported for this file', {
                    url: this.downloadUrl,
                    name: file.name,
                    size: file.size,
                    type: file.type,
                    secureContext: window.isSecureContext,
                });
            }
        } catch (error) {
            console.warn('GPX preload failed', { url: this.downloadUrl, error });
        }
    },

    async share() {
        if (!this.ready || !this.file || this.sharing) {
            return;
        }

        this.sharing = true;
        this.error = '';
        try {
            console.info('Sharing GPX', {
                url: this.downloadUrl,
                name: this.file.name,
                size: this.file.size,
                type: this.file.type,
                secureContext: window.isSecureContext,
            });
            await navigator.share({ files: [this.file], title: this.filename || this.file.name });
        } catch (error) {
            if (error && error.name === 'AbortError') {
                return;
            }
            console.error('GPX share failed:', {
                error,
                name: error?.name,
                message: error?.message,
                url: this.downloadUrl,
                fileName: this.file?.name,
                fileSize: this.file?.size,
                fileType: this.file?.type,
                secureContext: window.isSecureContext,
            });
            const name = error?.name ? `${error.name}: ` : '';
            this.error = `${name}${error?.message || String(error)}`;
        } finally {
            this.sharing = false;
        }
    },
}));

Alpine.start();

if (import.meta.env.PROD && 'serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        const base = (document.querySelector('meta[name="app-base-url"]')?.content || '').replace(/\/+$/, '');
        navigator.serviceWorker.register(`${base}/sw.js`, { scope: `${base}/` }).catch((error) => {
            console.error('Service worker registration failed:', error);
        });
    });
}
