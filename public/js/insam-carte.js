/*
 * INSAM BUS — carte de supervision de la flotte.
 *
 * Enregistrée comme asset du panel Filament (et non via @push) : un widget
 * chargé en différé ne voit pas ses scripts poussés atteindre la page.
 */

function carteSupervision(busInitiaux, arrets, centre) {
    return {
        carte: null,
        marqueurs: {},

        init() {
            // Leaflet est chargé en différé : on attend qu'il soit disponible.
            if (typeof L === 'undefined') {
                setTimeout(() => this.init(), 100);
                return;
            }

            this.carte = L.map(this.$refs.carte).setView(
                [centre.latitude, centre.longitude],
                13,
            );

            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '&copy; OpenStreetMap',
                maxZoom: 19,
            }).addTo(this.carte);

            this.dessinerArrets(arrets);
            this.dessinerBus(busInitiaux);
            this.cadrer(busInitiaux);

            window.addEventListener('bus-mis-a-jour', (e) => {
                this.dessinerBus(e.detail.bus);
            });

            // Leaflet mémorise la taille du conteneur à l'initialisation : sans
            // invalidateSize, une rotation d'écran ou l'ouverture du menu latéral
            // laisse des tuiles grises.
            const redimensionner = () => this.carte && this.carte.invalidateSize();

            window.addEventListener('resize', redimensionner);
            window.addEventListener('orientationchange', () => {
                setTimeout(redimensionner, 200);
            });

            if (typeof ResizeObserver !== 'undefined') {
                new ResizeObserver(redimensionner).observe(this.$refs.carte);
            }

            // Le conteneur peut encore être en cours de mise en page.
            setTimeout(redimensionner, 300);
        },

        dessinerArrets(liste) {
            liste.forEach((arret) => {
                // Le cercle matérialise la zone dans laquelle le pointage est accepté.
                L.circle([arret.latitude, arret.longitude], {
                    radius: arret.rayon,
                    color: arret.est_campus ? '#7c3aed' : '#64748b',
                    fillColor: arret.est_campus ? '#7c3aed' : '#94a3b8',
                    fillOpacity: 0.12,
                    weight: 1,
                })
                    .addTo(this.carte)
                    .bindPopup(
                        `<strong>${arret.nom}</strong><br>` +
                        `${arret.ligne ?? ''}<br>` +
                        `<span style="color:#64748b">Zone de validation : ${arret.rayon} m</span>`,
                    );
            });
        },

        dessinerBus(liste) {
            const vus = new Set();

            liste.forEach((bus) => {
                vus.add(bus.id);
                const position = [bus.latitude, bus.longitude];

                if (this.marqueurs[bus.id]) {
                    this.marqueurs[bus.id].setLatLng(position);
                    this.marqueurs[bus.id].setPopupContent(this.contenuPopup(bus));
                    return;
                }

                this.marqueurs[bus.id] = L.circleMarker(position, {
                    radius: 9,
                    color: '#ffffff',
                    weight: 2,
                    fillColor: bus.couleur,
                    fillOpacity: 1,
                })
                    .addTo(this.carte)
                    .bindPopup(this.contenuPopup(bus));
            });

            // Un bus qui ne remonte plus disparaît de la carte.
            Object.keys(this.marqueurs).forEach((id) => {
                if (!vus.has(Number(id))) {
                    this.carte.removeLayer(this.marqueurs[id]);
                    delete this.marqueurs[id];
                }
            });
        },

        contenuPopup(bus) {
            const lignes = [
                `<strong>${bus.immatriculation}</strong>`,
                `<span style="color:${bus.couleur}">${bus.statut}</span>`,
            ];

            if (bus.ligne) lignes.push(`Ligne : ${bus.ligne}`);
            if (bus.chauffeur) lignes.push(`Chauffeur : ${bus.chauffeur}`);
            if (bus.tour) lignes.push(bus.tour);
            if (bus.effectif !== null && bus.effectif !== undefined) {
                const taux = bus.occupation !== null ? ` (${bus.occupation} %)` : '';
                lignes.push(`Effectif : ${bus.effectif}${taux}`);
            }
            if (bus.vitesse) lignes.push(`Vitesse : ${bus.vitesse} km/h`);
            if (bus.releve_le) {
                lignes.push(`<span style="color:#64748b">Signal ${bus.releve_le}</span>`);
            }

            return lignes.join('<br>');
        },

        cadrer(liste) {
            if (!liste.length) return;

            const bornes = L.latLngBounds(liste.map((b) => [b.latitude, b.longitude]));
            this.carte.fitBounds(bornes, { padding: [50, 50], maxZoom: 15 });
        },
    };
}

// Alpine évalue x-data dans son propre contexte : la fonction doit être globale.
window.carteSupervision = carteSupervision;
