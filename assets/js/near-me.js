// Near-me page (#52): the "Meinen Standort verwenden" button and, when the server rendered a map element (a key is
// set), the Google Maps JavaScript API map. Self-contained, no imports. The two globals are Google's documented
// `gm_authFailure` hook and the `callback` the API calls once it is ready (a stated deviation from "no globals"): with
// `loading=async` the script's own load event comes before `google.maps.importLibrary` exists
// (developers.google.com/maps/documentation/javascript/load-maps-js-api). Names reach the DOM through textContent,
// venue and photo URLs through properties only. A pin's style follows the venue's package (#73): presentation only.
(() => {
    const geo = document.querySelector('form[data-near-me-geo]');
    if (geo && navigator.geolocation) {
        const button = geo.querySelector('button');
        const status = geo.querySelector('[data-near-me-geo-error]');
        const show = (text) => {
            status.textContent = text;
            status.hidden = false;
        };
        geo.hidden = false;
        geo.addEventListener('submit', (event) => {
            event.preventDefault();
            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
            show(geo.dataset.pending);
            navigator.geolocation.getCurrentPosition((position) => {
                geo.elements.lat.value = position.coords.latitude.toFixed(2);
                geo.elements.lng.value = position.coords.longitude.toFixed(2);
                // submit() fires no submit event, so this handler does not run again.
                geo.submit();
            }, () => {
                button.disabled = false;
                button.removeAttribute('aria-busy');
                show(geo.dataset.error);
                document.getElementById('nearby-ort')?.focus();
            }, { enableHighAccuracy: false, timeout: 10000, maximumAge: 600000 });
        });
    }

    const element = document.querySelector('[data-near-me-map]');
    if (!element) {
        return;
    }
    // The box has its height from the first paint; the line it holds without JS swaps for the canvas, same height.
    const canvas = element.querySelector('[data-near-me-canvas]');
    const error = element.querySelector('[data-near-me-error]');
    const data = element.dataset;
    error.hidden = true;
    canvas.hidden = false;

    let failed = false;
    const fallback = () => {
        if (failed) {
            return;
        }
        failed = true;
        canvas.hidden = true;
        error.hidden = false;
    };

    let pins;
    try {
        pins = JSON.parse(data.nearMePins);
    } catch {
        fallback();

        return;
    }

    const centre = data.centreLat ? { lat: Number(data.centreLat), lng: Number(data.centreLng) } : null;

    const span = (className, text) => {
        const node = document.createElement('span');
        node.className = className;
        node.textContent = text;

        return node;
    };

    // Built from DOM nodes: venue names are user data. One link per venue: cover photo, name, town and distance.
    const list = (venues) => {
        const ul = document.createElement('ul');
        ul.className = 'nearby-map__info';
        venues.forEach((venue) => {
            const li = document.createElement('li');
            const link = document.createElement('a');
            link.className = 'nearby-map__venue';
            link.href = venue.u;
            if (venue.f) {
                const img = document.createElement('img');
                img.src = venue.f;
                img.alt = '';
                img.width = 360;
                img.height = 240;
                img.setAttribute('loading', 'lazy');
                img.setAttribute('decoding', 'async');
                link.append(img);
            }
            link.append(span('nearby-map__name', venue.n));
            const facts = [venue.p, venue.k].filter(Boolean).join(' · ');
            if (facts) {
                link.append(span('nearby-map__facts', facts));
            }
            li.append(link);
            ul.append(li);
        });

        return ul;
    };

    const build = async () => {
        const maps = window.google.maps;
        const [{ LatLngBounds }, { Map, Circle, InfoWindow }, { AdvancedMarkerElement, PinElement }] = await Promise.all([
            maps.importLibrary('core'),
            maps.importLibrary('maps'),
            maps.importLibrary('marker'),
        ]);
        const tokens = getComputedStyle(document.documentElement);
        const token = (name) => tokens.getPropertyValue(name).trim();
        const accent = token('--c-accent-strong');
        const onAccent = token('--c-on-accent');
        // Gratis grey, Standard as before, Premium in the brand pink, larger and on top (G7). All small: at 1 the
        // pins of 900 venues hide the country.
        const styles = {
            free: { colour: token('--c-ink-muted'), scale: 0.6, z: 1 },
            standard: { colour: accent, scale: 0.6, z: 2 },
            premium: { colour: token('--c-accent'), scale: 0.75, z: 3 },
        };
        // The whole country zoomed out shows only Premium; the other pins join from this zoom on (about a canton). A
        // search around a place always shows them all: its 30 km circle opens below this zoom.
        const ALL_FROM = 10;
        const rest = [];
        const map = new Map(canvas, {
            mapId: data.mapId,
            center: centre ?? { lat: 46.8, lng: 8.23 },
            zoom: centre ? 10 : 7,
            gestureHandling: 'cooperative',
            streetViewControl: false,
            mapTypeControl: false,
        });
        const info = new InfoWindow();

        pins.forEach((pin) => {
            const count = pin.v.length;
            const style = styles[pin.t] ?? styles.standard;
            const marker = new AdvancedMarkerElement({
                map,
                position: { lat: pin.a, lng: pin.o },
                title: count > 1 ? data.labelGroup.replace('__count__', String(count)) : pin.v[0].n,
                gmpClickable: true,
                zIndex: style.z,
                content: new PinElement({
                    background: style.colour,
                    borderColor: style.colour,
                    glyphColor: onAccent,
                    glyphText: count > 1 ? String(count) : undefined,
                    scale: style.scale,
                }),
            });
            marker.addEventListener('gmp-click', () => {
                info.setContent(list(pin.v));
                info.open({ map, anchor: marker });
            });
            if (pin.t !== 'premium') {
                rest.push(marker);
            }
        });
        let all = true;
        const sift = () => {
            const show = map.getZoom() >= ALL_FROM;
            if (show !== all) {
                all = show;
                rest.forEach((marker) => {
                    marker.map = show ? map : null;
                });
            }
        };
        if (!centre) {
            map.addListener('zoom_changed', sift);
            sift();
        }

        if (centre) {
            const dot = document.createElement('div');
            dot.className = 'nearby-map__you';
            new AdvancedMarkerElement({ map, position: centre, title: data.labelYou, content: dot });
            const circle = new Circle({
                map,
                center: centre,
                radius: Number(data.radius),
                clickable: false,
                strokeColor: accent,
                strokeOpacity: 0.6,
                strokeWeight: 2,
                fillColor: accent,
                fillOpacity: 0.12,
            });
            map.fitBounds(circle.getBounds());
        } else if (pins.length > 0) {
            const bounds = new LatLngBounds();
            pins.forEach((pin) => bounds.extend({ lat: pin.a, lng: pin.o }));
            map.fitBounds(bounds);
        }
    };

    window.gm_authFailure = fallback;
    window.nearMeMapReady = () => {
        delete window.nearMeMapReady;
        build().catch(fallback);
    };
    const script = document.createElement('script');
    script.src = `https://maps.googleapis.com/maps/api/js?${new URLSearchParams({
        key: data.mapsKey,
        v: 'weekly',
        loading: 'async',
        language: 'de',
        region: 'CH',
        callback: 'nearMeMapReady',
    })}`;
    script.async = true;
    script.addEventListener('error', fallback);
    document.head.append(script);
})();
