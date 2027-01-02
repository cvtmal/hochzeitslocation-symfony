// Near-me page (#52): the "Meinen Standort verwenden" button and, when the server rendered a map element (a key is
// set), the Google Maps map. The two globals are Google's `gm_authFailure` hook and the `callback` the API calls once it
// is ready: the script's load event comes before `google.maps.importLibrary`. Names reach the DOM through textContent.
// A region page's map (GH-98) has `data-near-me-src` instead of pins: it waits for the page's load and for its box to be
// in view (below lg region-map.js opens it). Each start is one paid map load.
(() => {
    // The map waits for this: a page about to be left pays for none.
    let ready;
    const geo = document.querySelector('form[data-near-me-geo]');
    if (geo && navigator.geolocation) {
        const button = geo.querySelector('button');
        const status = geo.querySelector('[data-near-me-geo-error]');
        const show = (text) => {
            status.textContent = text;
            status.hidden = false;
        };
        geo.hidden = false;
        // With `stay` the browser already has the visitor's yes, no click is needed. The plain page then leaves the
        // history, or "back" would send them forward again. Who clicks or types meanwhile stays.
        const locate = (stay) => {
            let busy;
            const stop = () => {
                button.disabled = false;
                button.removeAttribute('aria-busy');
                status.hidden = true;
                stay?.();
            };
            if (stay) {
                document.onclick = document.onkeydown = () => {
                    busy = true;
                };
            }
            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
            show(geo.dataset.pending);
            navigator.geolocation.getCurrentPosition(({ coords }) => {
                if (busy) {
                    stop();

                    return;
                }
                geo.elements.lat.value = coords.latitude.toFixed(2);
                geo.elements.lng.value = coords.longitude.toFixed(2);
                if (stay) {
                    location.replace(`${geo.action}?${new URLSearchParams(new FormData(geo))}`);
                } else {
                    // submit() fires no submit event.
                    geo.submit();
                }
            }, () => {
                stop();
                if (!stay) {
                    show(geo.dataset.error);
                    document.getElementById('nearby-ort')?.focus();
                }
            }, { enableHighAccuracy: false, timeout: 10000, maximumAge: 600000 });
        };
        geo.addEventListener('submit', (event) => {
            event.preventDefault();
            locate();
        });
        if (!/[?&](lat|ort)=/.test(location.search)) {
            ready = navigator.permissions?.query({ name: 'geolocation' })
                .then(({ state }) => state === 'granted' && new Promise(locate), () => {});
        }
    }

    const element = document.querySelector('[data-near-me-map]');
    if (!element) {
        return;
    }
    // The line the box holds without JS swaps for the canvas, same height.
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
    const source = data.nearMeSrc;
    // Below lg a region's map fills the screen, and a tapped pin shows its venues under it.
    const narrow = source && window.matchMedia('(max-width: 1023.98px)');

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
        // Premium in the brand pink, larger and on top (G7). All small: at 1 the pins of 900 venues hide the country.
        const styles = {
            free: { colour: token('--c-ink-muted'), scale: 0.6, z: 1 },
            standard: { colour: accent, scale: 0.6, z: 2 },
            premium: { colour: token('--c-accent'), scale: 0.75, z: 3 },
        };
        // The whole country shows only Premium; the other pins join from this zoom on (about a canton). A search around
        // a place always shows them all: its circle opens below this zoom.
        const ALL_FROM = 10;
        const rest = [];
        const map = new Map(canvas, {
            mapId: data.mapId,
            center: centre ?? { lat: 46.8, lng: 8.23 },
            zoom: centre ? 10 : 7,
            gestureHandling: narrow?.matches ? 'greedy' : 'cooperative',
            streetViewControl: false,
            mapTypeControl: false,
        });
        const info = new InfoWindow();

        // The pin of the card under the pointer or with the focus, or the tapped one below lg.
        const byUrl = {};
        let lit;
        const light = (url) => {
            const next = byUrl[url];
            if (next === lit) {
                return;
            }
            [lit, next].forEach((pin) => {
                if (pin) {
                    pin.content.classList.toggle('nearby-map__pin--lit', pin === next);
                    pin.marker.zIndex = pin === next ? 4 : pin.z;
                }
            });
            lit = next;
        };

        pins.forEach((pin) => {
            const count = pin.v.length;
            const style = styles[pin.t] ?? styles.standard;
            const content = new PinElement({
                background: style.colour,
                borderColor: style.colour,
                glyphColor: onAccent,
                glyphText: count > 1 ? String(count) : undefined,
                scale: style.scale,
            });
            const marker = new AdvancedMarkerElement({
                map,
                position: { lat: pin.a, lng: pin.o },
                title: count > 1 ? data.labelGroup.replace('__count__', String(count)) : pin.v[0].n,
                gmpClickable: true,
                zIndex: style.z,
                content,
            });
            pin.v.forEach((venue) => {
                byUrl[venue.u] = { marker, content, z: style.z };
            });
            marker.addEventListener('gmp-click', () => {
                if (narrow?.matches) {
                    light(pin.v[0].u);
                    document.querySelector('[data-near-me-picked]').replaceChildren(list(pin.v));

                    return;
                }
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
        // A region is near enough for all of them.
        if (!centre && !source) {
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
        } else if (source && pins.length === 1) {
            // The bounds of one point are the closest zoom there is.
            map.setCenter({ lat: pins[0].a, lng: pins[0].o });
            map.setZoom(13);
        } else if (pins.length > 0) {
            const bounds = new LatLngBounds();
            pins.forEach((pin) => bounds.extend({ lat: pin.a, lng: pin.o }));
            map.fitBounds(bounds);
        }

        const cards = source && document.querySelector('[data-near-me-list]');
        if (cards) {
            const follow = ({ target }) => light(target.closest('.card')?.querySelector('.card__link').getAttribute('href'));
            const leave = () => light();
            cards.addEventListener('pointerover', follow);
            cards.addEventListener('focusin', follow);
            cards.addEventListener('pointerleave', leave);
            cards.addEventListener('focusout', leave);
        }
    };

    const load = () => {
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
    };

    if (!source) {
        try {
            pins = JSON.parse(data.nearMePins);
        } catch {
            fallback();

            return;
        }
        if (ready) {
            ready.then(load);
        } else {
            load();
        }

        return;
    }

    // The pins first: without any, Google is not asked.
    const fetchPins = async () => {
        const response = await fetch(source);
        pins = response.ok ? await response.json() : [];
        if (pins.length === 0) {
            throw new Error('no pins');
        }
        load();
    };
    const watch = () => {
        const observer = new IntersectionObserver((entries) => {
            if (entries.some((entry) => entry.isIntersecting)) {
                observer.disconnect();
                fetchPins().catch(fallback);
            }
        });
        observer.observe(element);
    };
    if (document.readyState === 'complete') {
        watch();
    } else {
        window.addEventListener('load', watch, { once: true });
    }
})();
