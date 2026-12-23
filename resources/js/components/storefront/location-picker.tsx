import { useEffect, useRef } from 'react';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

export interface PickedPlace {
    latitude: number;
    longitude: number;
    label: string;
    line1: string;
    area: string;
    city: string;
    postal_code: string;
}

interface LocationPickerProps {
    latitude: number | null;
    longitude: number | null;
    pickupLatitude: number | null;
    pickupLongitude: number | null;
    onPick: (place: PickedPlace) => void;
}

function dotIcon(color: string): L.DivIcon {
    return L.divIcon({
        className: 'vc-map-marker',
        html: `<span style="display:block;width:18px;height:18px;border-radius:999px;background:${color};border:3px solid #fff;box-shadow:0 2px 8px rgba(11,30,53,.35);"></span>`,
        iconSize: [18, 18],
        iconAnchor: [9, 9],
    });
}

export function LocationPicker({
    latitude,
    longitude,
    pickupLatitude,
    pickupLongitude,
    onPick,
}: LocationPickerProps) {
    const containerRef = useRef<HTMLDivElement | null>(null);
    const mapRef = useRef<L.Map | null>(null);
    const dropoffRef = useRef<L.Marker | null>(null);
    const pickupRef = useRef<L.Marker | null>(null);
    const onPickRef = useRef(onPick);
    onPickRef.current = onPick;

    useEffect(() => {
        if (!containerRef.current || mapRef.current) {
            return;
        }

        const initialLat =
            latitude ?? pickupLatitude ?? -1.267;
        const initialLng =
            longitude ?? pickupLongitude ?? 36.8065;

        const map = L.map(containerRef.current, {
            center: [initialLat, initialLng],
            zoom: 13,
            scrollWheelZoom: false,
        });

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution:
                '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noreferrer">OpenStreetMap</a> contributors',
        }).addTo(map);

        if (
            pickupLatitude !== null &&
            pickupLongitude !== null &&
            Number.isFinite(pickupLatitude) &&
            Number.isFinite(pickupLongitude)
        ) {
            pickupRef.current = L.marker([pickupLatitude, pickupLongitude], {
                icon: dotIcon('#0B1E35'),
                interactive: false,
            })
                .addTo(map)
                .bindTooltip('Store pickup point', { direction: 'top' });
        }

        map.on('click', (event: L.LeafletMouseEvent) => {
            const lat = Number(event.latlng.lat.toFixed(6));
            const lng = Number(event.latlng.lng.toFixed(6));

            dropoffRef.current?.setLatLng([lat, lng]);

            onPickRef.current({
                latitude: lat,
                longitude: lng,
                label: '',
                line1: '',
                area: '',
                city: '',
                postal_code: '',
            });
        });

        mapRef.current = map;

        window.setTimeout(() => map.invalidateSize(), 120);

        return () => {
            map.remove();
            mapRef.current = null;
            dropoffRef.current = null;
            pickupRef.current = null;
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    useEffect(() => {
        if (!mapRef.current) {
            return;
        }

        if (latitude === null || longitude === null) {
            dropoffRef.current?.remove();
            dropoffRef.current = null;
            return;
        }

        if (dropoffRef.current) {
            dropoffRef.current.setLatLng([latitude, longitude]);
        } else {
            dropoffRef.current = L.marker([latitude, longitude], {
                icon: dotIcon('#0B66FF'),
            })
                .addTo(mapRef.current)
                .bindTooltip('Delivery location', { direction: 'top' });
        }

        mapRef.current.panTo([latitude, longitude], { animate: true });
    }, [latitude, longitude]);

    return (
        <div className="vc-map">
            <div
                ref={containerRef}
                className="vc-map-canvas"
                aria-label="Delivery location map. Click to set your drop-off point."
            />
            <p className="vc-map-hint">
                Tap or click the map to drop your delivery pin, or search
                above for your street.
            </p>
        </div>
    );
}
