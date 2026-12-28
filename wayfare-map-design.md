# Wayfare V1 – Map and Location Search Implementation

We have finalized the mapping technology for **Wayfare V1**. Use **Leaflet + OpenStreetMap + Photon** for map rendering, location selection, and place search.

## 1. Technology Decisions

Use the following technologies:

- **Leaflet:** Interactive map rendering.
- **React-Leaflet:** React integration for Leaflet in Next.js.
- **OpenStreetMap:** Map data.
- **OpenStreetMap-compatible tile provider:** Map tiles and visual map display.
- **Photon API:** Place search, autocomplete, and geocoding.
- **PostgreSQL + PostGIS:** Geographic coordinate storage and queries.
- **Laravel:** Backend API and business logic.
- **Next.js + React + TypeScript:** Frontend implementation.

Do not introduce Google Maps, Google Places API, Google Routes API, or Mapbox into V1.

## 2. Required Features

### A. Interactive Map
- Display an interactive map using Leaflet.
- Allow users to zoom and pan.
- Allow users to click anywhere on the map to place a marker.
- Allow users to drag and reposition the marker.
- Display the currently selected location.
- Automatically capture latitude and longitude.
- Support mobile and desktop layouts.

### B. Place Search Using Photon
- Provide a search input above the map.
- Implement search-as-you-type autocomplete.
- Use Photon API to retrieve matching locations.
- Display matching search results in a dropdown.
- Allow users to select a search result.
- Automatically center the map on the selected location.
- Place a marker at the returned coordinates.
- Allow users to adjust the marker manually afterward.
- Implement debouncing to avoid unnecessary API requests.
- Handle empty results, loading states, API errors, and network failures.

Use Photon as a geocoding provider, not as the source of truth for saved places.

### C. Manual Location Selection
Users must still be able to select a location without searching.

If Photon cannot find a location:
- Allow the user to pan and zoom.
- Allow the user to click the map.
- Allow the user to drag the marker.
- Save the manually selected coordinates.

### D. Location Data
The frontend should submit coordinates to Laravel without requiring users to enter them manually.

Example request:

```json
{
  "name": "Magellan's Cross",
  "description": "Historical landmark in Cebu City",
  "category": "attraction",
  "latitude": 10.2949,
  "longitude": 123.9014
}
```

Laravel should validate the coordinates and convert them into the appropriate PostGIS geographic point representation.

## 3. Backend Architecture

Keep location search and map rendering separate from the core Places business logic.

Suggested responsibilities:

- **Places module:** Create, update, retrieve, and manage saved places.
- **Location integration:** Handle geocoding provider integrations.
- **Shared contracts:** Define provider-independent interfaces when appropriate.

Do not couple the Places module directly to Photon.

The system should allow us to replace Photon with Google Places API in V2 without redesigning the Places database or rewriting the core business logic.

## 4. Cost and API Considerations

Our V1 objective is to minimize external service costs.

- Do not introduce paid Google APIs.
- Do not introduce Mapbox.
- Use Photon for geocoding.
- Use an appropriate OpenStreetMap-compatible tile provider.
- Do not assume public OpenStreetMap tile servers provide unlimited free production usage.
- Respect Photon and tile-provider usage policies.
- Keep API endpoints and provider configurations in environment variables where appropriate.
- Consider caching search results to reduce unnecessary requests.
- Avoid making geocoding requests for every map interaction.

## 5. V2 Compatibility

Keep the architecture extensible for future integration with:

- Google Places API – place discovery and recommendations.
- Google Maps Platform – advanced map functionality.
- Google Routes API – road distance, travel duration, and directions.

These integrations are explicitly out of scope for V1.

## 6. Implementation Guidelines

Before implementation:

1. Review the existing Wayfare frontend and backend structures.
2. Follow the established module organization and coding conventions.
3. Avoid creating duplicate services, components, or abstractions.
4. Do not unnecessarily restructure existing modules.
5. Keep map components reusable.
6. Use TypeScript types for location data and Photon API responses.
7. Handle Leaflet's browser-only rendering requirements properly in Next.js using client components and dynamic imports where necessary.
8. Ensure API validation, error handling, and database transactions follow existing backend conventions.

**Final requirement:** Implement Leaflet + OpenStreetMap + Photon as the official mapping and location-search solution for Wayfare V1. Keep the integration provider-independent so we can introduce Google Maps and Google Places in V2 without major architectural changes.