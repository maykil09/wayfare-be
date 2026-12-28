Wayfare Backend Development Plan
This is the consolidated backend development roadmap for Wayfare, including the complete Docker infrastructure setup, Laravel foundation, database architecture, application modules, integrations, testing, and production deployment.

The recommended approach is to build Wayfare as a Laravel modular monolith, containerized using Docker Compose. Establish the infrastructure first, verify that all services communicate correctly, and then implement the application modules incrementally.
1. Final Backend Architecture
1.1 Technology stack
Layer	Technology	Responsibility
Reverse proxy	Nginx	HTTP requests and PHP-FPM forwarding
Backend runtime	PHP-FPM	Executes Laravel
Backend framework	Laravel	API and business logic
Database	PostgreSQL	Persistent application data
Geospatial database	PostGIS	Location-based queries
Cache	Redis	Caching and temporary data
Queue	Laravel Queue + Redis	Background processing
Scheduler	Laravel Scheduler	Scheduled tasks
Containerization	Docker	Application and service containers
Orchestration	Docker Compose	Container lifecycle and networking
Authentication	Laravel Sanctum	API authentication
Maps	Google Maps Platform	Maps, places, and routes
Media storage	Cloudinary / S3-compatible storage	Photos and videos
Testing	Pest / PHPUnit	Automated backend testing
1.2 High-level architecture
Next.js Frontend

User application and Admin dashboard
HTTP / HTTPS
Nginx

Reverse proxy · HTTP entry point
FastCGI
Laravel API — PHP-FPM

Business logic · Authentication · Modules · Integrations
PostgreSQL + PostGIS

Persistent database
Redis

Cache · Queue · Rate limits
Queue Worker

Background jobs
Scheduler

Scheduled tasks
External Services

Google Maps Platform · Google Places · Google Routes · Cloudinary / Object Storage · Email Provider
The queue worker and scheduler are separate containers, but they use the same Laravel application image as the API.

This separation allows you to scale background processing independently without running multiple Laravel application instances unnecessarily.
2. Phase 1 — Project Foundation and Docker Infrastructure
Priority 1
 Complete this phase before implementing the business modules.

The objective is to establish a working local development environment where Laravel, Nginx, PostgreSQL, PostGIS, and Redis communicate through Docker networking.
2.1 Initialize the backend project
Create the backend repository:
mkdir wayfare-backend
cd wayfare-backend
Install Laravel using Composer:
composer create-project laravel/laravel .
You can initially create the Laravel project locally and then introduce Docker, or create it using a Composer container. Either approach is fine.

Initialize Git:
git init
Create the initial project directories:
wayfare-backend/
├── app/
│   ├── Modules/
│   ├── Http/
│   ├── Providers/
│   └── Shared/
├── bootstrap/
├── config/
├── database/
│   ├── factories/
│   ├── migrations/
│   └── seeders/
├── docker/
│   ├── nginx/
│   │   └── default.conf
│   ├── php/
│   │   └── Dockerfile
│   └── postgres/
│       └── init/
├── public/
├── resources/
├── routes/
├── storage/
├── tests/
├── .dockerignore
├── .env
├── .env.example
├── Dockerfile
├── docker-compose.yml
├── docker-compose.dev.yml
├── docker-compose.prod.yml
└── artisan
The structure above is an initial infrastructure-oriented structure. You can expand app/Modules and app/Shared as the application architecture develops.
2.2 Define Docker services
You will have six main services:
Service	Image / Build	Purpose
nginx	Nginx	Handles incoming HTTP requests
app	Custom PHP-FPM	Runs Laravel API
postgres	PostGIS PostgreSQL	Database
redis	Redis	Cache and queue storage
queue	Same PHP-FPM image	Processes background jobs
scheduler	Same PHP-FPM image	Runs scheduled Laravel tasks
Why separate containers?
- Nginx handles HTTP traffic.
- PHP-FPM executes Laravel code.
- PostgreSQL stores application data.
- Redis handles fast temporary data and queued jobs.
- Queue workers process time-consuming operations.
- Scheduler runs periodic tasks.
This separation makes troubleshooting, maintenance, and scaling easier.
2.3 Configure the PHP Docker image
Create:
docker/php/Dockerfile
Use a PHP-FPM image compatible with your chosen Laravel and PHP versions.

Install the following PHP extensions:
Extension	Purpose
pdo_pgsql	Laravel PostgreSQL connectivity
pgsql	PostgreSQL support
redis / phpredis	Redis integration
pcntl	Queue worker process management
intl	Internationalization
zip	Archive handling
gd	Image processing support
opcache	PHP performance optimization
bcmath	Precise numerical operations
mbstring	Multibyte string handling
exif	Image metadata handling
Also install Composer.

Important: Use the same PHP application image for app, queue, and scheduler. Their container commands will differ, but the underlying code and installed dependencies should remain consistent.

Keep separate development and production configurations where necessary.
2.4 Configure Nginx
Create:
docker/nginx/default.conf
Nginx will be the entry point for HTTP requests.

Its responsibilities:
1. Receive requests from the frontend.
2. Forward PHP requests to PHP-FPM.
3. Serve Laravel's public files when necessary.
4. Forward the appropriate request headers.
5. Handle request body size and timeouts.
6. Write access and error logs.
Your Nginx configuration should use:
root /var/www/html/public;
PHP requests should be forwarded to:
fastcgi_pass app:9000;
The app hostname refers to the PHP-FPM service inside Docker Compose's internal network.

Also configure:
- try_files for Laravel's front controller.
- SCRIPT_FILENAME.
- fastcgi_params.
- client_max_body_size.
- FastCGI timeouts.
- Forwarded headers for proxy and HTTPS handling.
Do not expose PHP-FPM directly to the public internet.
2.5 Configure PostgreSQL with PostGIS
Use a PostGIS-enabled PostgreSQL Docker image rather than a standard PostgreSQL image.

PostGIS is important because Wayfare needs geospatial functionality, including:
- Nearby place searches.
- Distance calculations.
- Location-based recommendations.
- Geographic filtering.
- Spatial queries involving trip destinations.
Create the initial database:
Database: wayfare
Username: wayfare_user
Password: [secure password]
Enable PostGIS:
CREATE EXTENSION IF NOT EXISTS postgis;
You can enable it through a Laravel migration or an initialization script.

Verify the installation:
SELECT PostGIS_Version();
Configure Laravel:
DB_CONNECTION=pgsql
DB_HOST=postgres
DB_PORT=5432
DB_DATABASE=wayfare
DB_USERNAME=wayfare_user
DB_PASSWORD=your_database_password
Important: Inside Docker, use postgres as the database hostname, not localhost.

localhost inside a container refers to that container itself.
2.6 Configure Redis
Redis will handle:
- Application caching.
- Queue storage.
- API rate limiting.
- Temporary data.
- Optional session storage.
Laravel configuration:
REDIS_CLIENT=phpredis
REDIS_HOST=redis
REDIS_PASSWORD=null
REDIS_PORT=6379

CACHE_STORE=redis
QUEUE_CONNECTION=redis
Keep Redis separate from PostgreSQL. Redis should not be treated as the permanent source of truth for application records.

For initial development, you can use a Redis named volume if you want persistence across container recreation. In production, decide whether Redis persistence is needed for your queue workload and configure it accordingly.
2.7 Configure Docker Compose
Create:
docker-compose.yml
This file defines the services and how they communicate.

Your Compose configuration should include:
Nginx
- Build or use the Nginx image.
- Mount the Nginx configuration.
- Connect to the application network.
- Expose the HTTP port.
- Depend on the PHP-FPM service being available.
Laravel app
- Build the custom PHP image.
- Mount the Laravel source code in development.
- Load environment variables.
- Connect to PostgreSQL and Redis.
- Use PHP-FPM as its startup command.
PostgreSQL
- Use the PostGIS-enabled image.
- Configure database credentials.
- Mount a named data volume.
- Add a health check.
- Do not expose the database publicly in production.
Redis
- Use the Redis image.
- Configure its persistence and memory policy as appropriate.
- Add a health check.
- Keep it on the internal application network.
Queue worker
Use the same application image.

Command:
php artisan queue:work redis
This container handles background processing.
Scheduler
Use the same application image.

Command:
php artisan schedule:work
This container executes scheduled Laravel tasks.
Docker network
Create an internal network shared by the application services.

Expected communication:
nginx     → app
app       → postgres
app       → redis
queue     → postgres
queue     → redis
scheduler → postgres
scheduler → redis
Only Nginx needs a public HTTP port.
Docker volumes
Create persistent volumes for:
postgres_data
redis_data
Laravel storage can use a mounted volume if you need local persistent storage.

For user-uploaded trip photos and videos, use Cloudinary or S3-compatible object storage rather than relying on the Laravel container filesystem.
2.8 Separate development and production configurations
Use three Compose files:
File	Purpose
docker-compose.yml	Common service definitions
docker-compose.dev.yml	Development-specific settings
docker-compose.prod.yml	Production-specific settings
Development configuration:
- Mount local source code.
- Enable development PHP settings.
- Expose the Nginx port locally.
- Optionally expose PostgreSQL and Redis ports to your host.
- Enable convenient logs and debugging.
Production configuration:
- Disable APP_DEBUG.
- Do not mount development source directories.
- Do not expose PostgreSQL or Redis publicly.
- Use secure secrets.
- Enable production PHP OPcache.
- Configure HTTPS.
- Add restart policies and health checks.
- Use persistent database storage.
This keeps your local development environment convenient without compromising production security.
2.9 Configure Laravel environment variables
Example .env:
APP_NAME=Wayfare
APP_ENV=local
APP_KEY=
APP_DEBUG=true
APP_URL=http://localhost

DB_CONNECTION=pgsql
DB_HOST=postgres
DB_PORT=5432
DB_DATABASE=wayfare
DB_USERNAME=wayfare_user
DB_PASSWORD=your_database_password

REDIS_CLIENT=phpredis
REDIS_HOST=redis
REDIS_PORT=6379
REDIS_PASSWORD=null

CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=database
Keep real credentials out of Git. Commit .env.example with placeholder values only.
2.10 Start and verify Docker
Build the containers:
docker compose build
Start the services:
docker compose up -d
Check container status:
docker compose ps
Check logs:
docker compose logs -f nginx
docker compose logs -f app
docker compose logs -f postgres
docker compose logs -f redis
Verify Laravel:
docker compose exec app php artisan about
Run migrations:
docker compose exec app php artisan migrate
Verify Redis:
docker compose exec redis redis-cli ping
Expected response:
PONG
Verify PostGIS:
docker compose exec postgres \
  psql -U wayfare_user -d wayfare \
  -c "SELECT PostGIS_Version();"
Finally, access the API through Nginx.
Phase completion criteria
- All six containers start successfully.
- Nginx forwards requests to Laravel.
- Laravel connects to PostgreSQL.
- PostGIS is enabled.
- Laravel connects to Redis.
- Queue worker starts successfully.
- Scheduler starts successfully.
- Database migrations execute successfully.
- Database data persists after container recreation.
3. Phase 2 — Laravel Application Foundation
Once Docker is working, establish the application's architectural conventions before implementing business logic.
3.1 Modular monolith architecture
Organize the backend into business modules rather than placing all application logic in generic Laravel directories.

Proposed modules:
Module	Responsibility
Identity	Authentication and account access
Users	User profiles and preferences
Trips	Trip creation and management
Membership	Trip participants and roles
Invitations	Inviting users to trips
Places	Places and destination discovery
Suggestions	Place suggestions and voting
Itinerary	Trip schedule and activities
Maps	Google Maps and Routes integrations
Albums	Trip albums
Media	Photos and video management
Notifications	User notifications
Activity	Activity logs and audit trails
Admin	Platform administration
Your Shared directory should contain reusable infrastructure and cross-module components.

Recommended initial areas:
app/
└── Shared/
    ├── Exceptions/
    ├── Contracts/
    ├── Enums/
    ├── Traits/
    ├── Helpers/
    └── Integrations/
Avoid turning Shared into a place for unrelated business logic. Business rules should remain inside their respective modules.
3.2 Establish architectural conventions
Before implementing modules, define:
- Naming conventions.
- Module boundaries.
- Request validation conventions.
- API response formats.
- Exception handling.
- Service and repository responsibilities.
- Transaction management.
- Authorization conventions.
- Database migration conventions.
- Testing conventions.
A possible request flow:
HTTP Request
    ↓
Route
    ↓
Middleware
    ↓
Form Request Validation
    ↓
Controller
    ↓
Application Service / Action
    ↓
Model / Database
    ↓
Resource / API Response
Use controllers primarily for HTTP concerns. Put business rules in application services or actions.

Repositories are optional. Introduce them where they genuinely provide value, rather than adding one for every model automatically.
3.3 API versioning
Use:
/api/v1
Organize your routes around functional domains:
/api/v1/auth
/api/v1/users
/api/v1/trips
/api/v1/invitations
/api/v1/places
/api/v1/suggestions
/api/v1/votes
/api/v1/itinerary
/api/v1/routes
/api/v1/albums
/api/v1/media
/api/v1/notifications
/api/v1/admin
Establish consistent success and error responses.

Example:
{
  "success": true,
  "message": "Trip created successfully.",
  "data": {
    "id": "trip-id"
  }
}
For errors, return a consistent structure containing a message, error code where useful, and validation details when applicable.
3.4 Configure authentication
Use Laravel Sanctum.

For your Next.js frontend, use Sanctum's cookie-based authentication approach:
- HTTP-only cookies.
- Secure cookies in production.
- CSRF protection.
- Correct CORS configuration.
- Correct stateful domain configuration.
- Session expiration and invalidation.
Avoid storing long-lived authentication tokens in browser local storage.
3.5 Configure exception handling and logging
Establish centralized handling for:
- Validation exceptions.
- Authentication failures.
- Authorization failures.
- Missing records.
- Business rule violations.
- External API errors.
- Database errors.
- Unexpected server errors.
Use structured logging with contextual identifiers such as:
- user_id
- trip_id
- request_id
- module
- operation
Never log passwords, access tokens, private credentials, or sensitive personal data.
3.6 Testing foundation
Set up Pest or PHPUnit.

Create a test structure that covers:
- Unit tests.
- Feature tests.
- API tests.
- Authorization tests.
- Integration tests.
Use factories and seeders for test data.

Establish a testing convention early: every important business rule should have automated coverage.
4. Phase 3 — Identity and Users Module
This is the first functional module to implement.
4.1 Identity module
Responsibilities:
- Registration.
- Login.
- Logout.
- Session management.
- Password reset.
- Email verification.
- Authentication middleware.
- Account status validation.
Suggested endpoints:
POST /auth/register
POST /auth/login
POST /auth/logout
POST /auth/forgot-password
POST /auth/reset-password
POST /auth/email/verification-notification
GET  /auth/me
Business rules:
1. A user must have a verified email if verification is required by the application.
2. Suspended or disabled users cannot authenticate normally.
3. Users can only access protected endpoints after authentication.
4. Logout invalidates the active session.
4.2 Users module
Responsibilities:
- View profile.
- Update profile.
- Upload profile image.
- Update personal preferences.
- Manage account information.
Suggested database table:

users
Column	Purpose
id	Primary key
name	Full name
email	Unique email
password	Hashed password
profile_photo	Profile image reference
email_verified_at	Verification timestamp
status	Account status
platform_role	user or admin
created_at	Creation date
updated_at	Last update
Keep the platform role separate from trip membership roles.

A user can be a platform administrator while being a regular member of a particular trip.
5. Phase 4 — Trips and Membership Modules
This is the core of Wayfare.
5.1 Trips module
Responsibilities:
- Create trips.
- Update trips.
- View trip details.
- Delete or archive trips according to policy.
- Manage trip status.
- Manage trip visibility.
- Manage trip dates and destination.
Suggested database table:

trips
Column	Purpose
id	Primary key
host_id	User who owns the trip
name	Trip name
description	Trip description
destination	Main destination
start_date	Trip start date
end_date	Trip end date
status	Trip lifecycle status
visibility	Private or public, if supported
created_at	Creation date
updated_at	Last update
Trip lifecycle:
Planning
   ↓
Upcoming
   ↓
Ongoing
   ↓
Completed
The backend should enforce lifecycle transitions.
Important trip rules
- The host controls trip lifecycle.
- A completed trip is read-only for planning changes.
- New participants can be added during planning, upcoming, and ongoing.
- New participants cannot be added after completion.
- The host should automatically become a trip member.
- Administrative moderation should not silently change the trip's lifecycle status.
5.2 Membership module
Responsibilities:
- Add members.
- Remove members.
- List participants.
- Manage trip roles.
- Check member permissions.
- Verify access to a trip.
Suggested table:

trip_members
Column	Purpose
id	Primary key
trip_id	Related trip
user_id	Related user
role	Host or member
joined_at	Membership date
Use a unique constraint on:
trip_id + user_id
This prevents duplicate memberships.

Suggested roles:
- host
- member
Do not automatically give a trip member host-level permissions.
5.3 Invitations module
Responsibilities:
- Create invitations.
- Invite existing users.
- Support invitation acceptance.
- Support invitation rejection.
- Track invitation expiration.
- Resend invitations.
- Revoke invitations.
Suggested table:

trip_invitations
Column	Purpose
id	Primary key
trip_id	Related trip
inviter_id	User sending invitation
invitee_email	Email of invitee
token	Invitation token or secure token hash
status	Pending, accepted, rejected, expired, revoked
expires_at	Expiration timestamp
accepted_at	Acceptance timestamp
created_at	Creation date
Invitation workflow
Host sends invitation
        ↓
Invitation created
        ↓
Notification sent
        ↓
Invitee opens invitation
        ↓
Invitee accepts
        ↓
Validate invitation and trip status
        ↓
Create trip membership
        ↓
Mark invitation accepted
Important: perform invitation acceptance and membership creation inside a database transaction.
Rules to enforce
1. Only authorized trip members, according to your invitation policy, can invite others.
2. Invitation tokens must be difficult to guess.
3. Expired invitations cannot be accepted.
4. Duplicate membership must be prevented.
5. A completed trip cannot accept new participants.
6. Check the trip status both when the invitation is created and when it is accepted.
This avoids accepting an invitation that was valid when created but became invalid after the trip was completed.
6. Phase 5 — Places and Destination Discovery
Wayfare uses Google Places API (New) for discovering real-world places.

The backend should act as the integration layer between the frontend and Google.
6.1 Places module
Responsibilities:
- Search for places.
- Retrieve place details.
- Retrieve photos and other supported place information.
- Save places to a trip.
- Manually create places.
- Validate place information.
- Prevent duplicate trip places.
Google Places API should be the source for external place discovery, while PostgreSQL stores the places users actually save and manage in Wayfare.
6.2 Google Places integration
Create an integration service inside the Maps or Shared integration area.

Example responsibilities:
GooglePlacesService
├── searchPlaces()
├── getPlaceDetails()
├── getPlacePhotos()
└── normalizePlaceResponse()
Use Google Places API (New).

The backend should:
1. Receive search parameters from the frontend.
2. Validate search parameters.
3. Call Google Places.
4. Normalize the response.
5. Return only the fields the frontend needs.
6. Handle API errors and rate limits.
Use field masks to request only necessary fields. This helps manage API costs.

Do not expose your server-side Google API key to the browser.
6.3 Suggested database tables
places
Column	Purpose
id	Primary key
google_place_id	Google place identifier, nullable for manual places
name	Place name
description	Description
address	Formatted address
latitude	Latitude
longitude	Longitude
location	PostGIS geography/geometry point
source	Google or manual
created_by	User who created it
created_at	Creation date
Consider using a unique constraint for non-null Google Place IDs where appropriate.

trip_places
Column	Purpose
id	Primary key
trip_id	Related trip
place_id	Related place
added_by	User who added it
status	Suggested, approved, or other agreed status
notes	Additional information
created_at	Creation date
Use a unique constraint on trip_id + place_id if a place should only appear once per trip.
6.4 Manual place creation
Not every destination will necessarily exist in Google Places.

Allow users to add a place manually.

For example:
- Private property.
- Local meetup point.
- Unlisted tourist destination.
- Custom activity location.
Manual places should have a source of manual and should not require a Google Place ID.

Validate their coordinates and other required fields.
6.5 Destination recommendations
Allow users to discover places based on a destination.

Example:
Cebu
  ├── Restaurants
  ├── Tourist Attractions
  ├── Hotels
  ├── Cafes
  ├── Beaches
  └── Activities
Use Google Places search capabilities and normalize results into a consistent format.

Keep discovery separate from adding places to a trip. Searching for a place should not automatically create a saved trip place.
7. Phase 6 — Suggestions and Voting Module
This module supports collaborative trip planning.
7.1 Suggestions
Responsibilities:
- Suggest places.
- View suggestions.
- Approve or reject suggestions if your policy requires it.
- Track who suggested a place.
- Manage suggestion status.
Suggested table:

place_suggestions
Column	Purpose
id	Primary key
trip_id	Related trip
place_id	Suggested place
suggested_by	User who suggested it
status	Pending, approved, rejected
notes	Suggestion details
created_at	Creation date
You can either reuse trip_places with different statuses or keep suggestions in a dedicated table. Choose based on whether suggestions need a separate lifecycle and history.

For Wayfare, a dedicated suggestions table is useful if suggestion review and voting are distinct from confirmed itinerary entries.
7.2 Voting
Responsibilities:
- Vote for a suggested place.
- Remove or change a vote.
- Retrieve vote counts.
- Rank suggested places.
Suggested table:

place_votes
Column	Purpose
id	Primary key
suggestion_id	Related suggestion
user_id	Voter
vote	Vote value
created_at	Creation date
Use a unique constraint on:
suggestion_id + user_id
This prevents users from voting multiple times on the same suggestion.
Voting rules
- Only trip members can vote.
- A user can vote according to the defined voting policy.
- Users can change or remove their vote if allowed.
- Votes are associated with a specific trip suggestion.
- Suggestions should be ranked using database aggregation rather than trusting frontend-calculated counts.
7.3 Recommendation ranking
You previously wanted to rank suggestions using location proximity.

Separate the ranking logic into components:
1. Vote score.
2. Distance from other planned places.
3. Destination relevance.
4. Optional user preferences.
For example:
Final ranking =
    Vote score
    + Proximity score
    + Relevance score
Keep the scoring weights configurable.

Do not make proximity the only ranking factor. A popular place might be worth including even if it is farther away.
8. Phase 7 — Itinerary Module
Once a trip has places and suggestions, users can organize their trip schedule.
8.1 Responsibilities
- Create itinerary days.
- Add activities.
- Assign places to days.
- Set activity times.
- Reorder activities.
- Edit or remove activities.
- Retrieve itinerary by date.
8.2 Database structure
itinerary_days
Column	Purpose
id	Primary key
trip_id	Related trip
date	Itinerary date
title	Optional day title
notes	Additional notes
itinerary_items
Column	Purpose
id	Primary key
itinerary_day_id	Related itinerary day
place_id	Related place, nullable for custom activities
title	Activity title
description	Activity details
start_time	Start time
end_time	End time
sort_order	Ordering
created_by	User who added it
8.3 Business rules
- An itinerary day must belong to a trip.
- An itinerary item must belong to a valid itinerary day.
- The associated place must be available to that trip if a place is referenced.
- Only authorized members can edit itinerary information.
- Completed trips should not allow normal itinerary modifications.
- Date and time validation must respect the trip's timezone.
8.4 Reordering
Allow the frontend to reorder itinerary items.

The backend should validate the submitted order and persist it transactionally.

Do not rely only on client-side ordering.
9. Phase 8 — Maps and Routes Module
This module handles Google Maps and Routes integration.

It is separate from Places because discovering a place and calculating a route are different responsibilities.
9.1 Google Maps integration
Use:
- Google Maps JavaScript API for frontend map rendering.
- Google Places API (New) for place discovery.
- Google Routes API for route calculations.
The frontend can render the map, markers, and route visualization. The backend manages application-level route requests and the data associated with trips.
9.2 Routes module
Responsibilities:
- Calculate routes between places.
- Calculate travel duration.
- Calculate distance.
- Support different travel modes.
- Calculate routes between itinerary activities.
- Provide route information to the frontend.
Example:
Trip Itinerary

Place A
   ↓
Place B
   ↓
Place C
   ↓
Place D
9.3 Google Routes API integration
Create a service responsible for:
GoogleRoutesService
├── computeRoute()
├── computeRouteMatrix()
└── normalizeRouteResponse()
Use the Routes API for:
- Route calculation.
- Travel duration.
- Distance.
- Route alternatives where supported.
- Route matrix calculations for multiple destinations.
For route optimization, do not assume that simply connecting places in their current itinerary order produces the shortest or most practical route.

Consider route matrix calculations to compare travel costs between locations.
9.4 Caching
Route calculations can become expensive.

Use Redis caching where appropriate.

Cache keys should consider:
- Origin.
- Destination.
- Travel mode.
- Relevant routing preferences.
- Any options that change the returned route.
Set a reasonable expiration time.

Avoid caching results indefinitely because road conditions and route data can change.
9.5 API key security
Maintain separate keys for frontend and backend use.
- Frontend key: restricted to approved website origins and required browser APIs.
- Backend key: restricted to server usage and the necessary Google APIs.
Never expose a server-side key through API responses or frontend environment variables.
10. Phase 9 — Albums and Media Modules
Wayfare includes collaborative sharing of trip photos and videos.

Keep album management separate from media processing.
10.1 Albums module
Responsibilities:
- Create albums.
- Rename albums.
- Delete albums.
- Retrieve trip albums.
- Manage album access.
- Organize media by album.
Suggested table:

albums
Column	Purpose
id	Primary key
trip_id	Related trip
name	Album name
description	Album description
created_by	Creator
created_at	Creation date
10.2 Media module
Responsibilities:
- Upload photos.
- Upload videos.
- Retrieve media.
- Delete media.
- Associate media with albums.
- Track uploader.
- Validate file types and sizes.
- Generate thumbnails where necessary.
Suggested table:

media
Column	Purpose
id	Primary key
album_id	Related album
uploaded_by	User who uploaded it
file_name	Original filename
storage_path	Object storage reference
mime_type	File MIME type
file_size	File size
media_type	Image or video
thumbnail_path	Thumbnail reference
status	Processing status
created_at	Upload date
10.3 Object storage
Use Cloudinary initially or an S3-compatible storage provider.

The backend should not store large image or video files directly inside PostgreSQL.

Store only metadata and storage references.
10.4 Background processing
Use Redis queues for:
- Thumbnail generation.
- Image optimization.
- Video processing.
- Media metadata extraction.
- Upload notifications.
This keeps upload-related API requests responsive.
10.5 Media access rules
- Only authorized trip members can view private trip media.
- Only authorized members can upload media.
- Deletion should respect uploader and trip permissions.
- Completed trips can retain read-only access to media.
- Validate file content, MIME type, size, and storage permissions.
11. Phase 10 — Notifications Module
Notifications help participants stay updated on trip activities.
11.1 Notification events
Potential events:
- Trip invitation received.
- Invitation accepted.
- New participant joined.
- New place suggested.
- Suggestion approved.
- New vote received.
- Itinerary updated.
- New album created.
- New media uploaded.
11.2 Notification implementation
Use Laravel Notifications.

Initially support:
- Database notifications.
- Email notifications.
Later, consider push notifications if you introduce a mobile application.
11.3 Queue integration
Notifications should generally be queued.

For example:
User creates invitation
        ↓
Invitation saved
        ↓
Notification job dispatched
        ↓
Queue worker processes job
        ↓
Email sent
Do not make a user wait for an external email provider to respond before returning a successful invitation creation response, provided the notification job has been safely queued.
12. Phase 11 — Activity and Audit Module
Wayfare is collaborative, so recording important actions is useful.
12.1 Activity tracking
Track events such as:
- Trip created.
- Trip updated.
- Member joined.
- Invitation accepted.
- Place added.
- Suggestion submitted.
- Vote changed.
- Itinerary updated.
- Album created.
- Media uploaded.
Suggested table:

activities
Column	Purpose
id	Primary key
trip_id	Related trip
user_id	Actor
action	Action identifier
subject_type	Related model type
subject_id	Related model ID
metadata	Additional JSON information
created_at	Event date
Use JSON metadata for additional contextual details.

Avoid putting large media data or unnecessary personal information into activity records.
12.2 Audit trail
Maintain audit records for actions that require traceability, especially administrative operations.

You can use a separate audit log table or a dedicated audit mechanism.

Important administrative events include:
- User suspension.
- Trip moderation.
- Administrative access to trip content.
- Role changes.
- Platform settings changes.
13. Phase 12 — Platform Admin Module
The admin dashboard should be separated logically from ordinary user functionality.

It can use the same Laravel backend and database.
13.1 Platform roles
Keep two authorization systems separate:
Authorization	Examples
Platform role	user, admin
Trip role	host, member
A platform administrator should not automatically receive trip-host permissions.
13.2 Admin features
Feature	Responsibility
Dashboard	Platform statistics
User management	View and manage user accounts
Trip management	Review and moderate trips
Reports	Handle reported content
Settings	Manage platform configuration
Audit logs	Review administrative activity
13.3 Authorization
Use Laravel Policies and Gates.

Admin endpoints should have dedicated authorization middleware or policies.

Do not rely on hiding admin UI elements in the frontend.

The backend must independently verify administrative permissions.

For sensitive administrative access to private trip content, require a reason and record the access in an audit log.
13.4 Moderation versus trip lifecycle
Keep these separate.

For example:
Trip lifecycle:
planning
upcoming
ongoing
completed

Moderation:
normal
under_review
restricted
removed
A trip being flagged for moderation should not automatically mean it is completed.
14. Phase 13 — Database Architecture and Optimization
Once the main modules are implemented, review the entire data model.
14.1 Database relationship overview
#chatgpt-mermaid-_r_5mf_{font-family:-apple-system-body,ui-sans-serif,-apple-system,system-ui,"Segoe UI",Helvetica,"Apple Color Emoji",Arial,sans-serif,"Segoe UI Emoji","Segoe UI Symbol";font-size:16px;fill:rgb(13, 13, 13);}@keyframes edge-animation-frame{from{stroke-dashoffset:0;}}@keyframes dash{to{stroke-dashoffset:0;}}#chatgpt-mermaid-_r_5mf_ .edge-animation-slow{stroke-dasharray:9,5!important;stroke-dashoffset:900;animation:dash 50s linear infinite;stroke-linecap:round;}#chatgpt-mermaid-_r_5mf_ .edge-animation-fast{stroke-dasharray:9,5!important;stroke-dashoffset:900;animation:dash 20s linear infinite;stroke-linecap:round;}#chatgpt-mermaid-_r_5mf_ .error-icon{fill:rgb(243, 243, 243);}#chatgpt-mermaid-_r_5mf_ .error-text{fill:rgb(13, 13, 13);stroke:rgb(13, 13, 13);}#chatgpt-mermaid-_r_5mf_ .edge-thickness-normal{stroke-width:1px;}#chatgpt-mermaid-_r_5mf_ .edge-thickness-thick{stroke-width:3.5px;}#chatgpt-mermaid-_r_5mf_ .edge-pattern-solid{stroke-dasharray:0;}#chatgpt-mermaid-_r_5mf_ .edge-thickness-invisible{stroke-width:0;fill:none;}#chatgpt-mermaid-_r_5mf_ .edge-pattern-dashed{stroke-dasharray:3;}#chatgpt-mermaid-_r_5mf_ .edge-pattern-dotted{stroke-dasharray:2;}#chatgpt-mermaid-_r_5mf_ .marker{fill:rgb(143, 143, 143);stroke:rgb(143, 143, 143);}#chatgpt-mermaid-_r_5mf_ .marker.cross{stroke:rgb(143, 143, 143);}#chatgpt-mermaid-_r_5mf_ svg{font-family:-apple-system-body,ui-sans-serif,-apple-system,system-ui,"Segoe UI",Helvetica,"Apple Color Emoji",Arial,sans-serif,"Segoe UI Emoji","Segoe UI Symbol";font-size:16px;}#chatgpt-mermaid-_r_5mf_ p{margin:0;}#chatgpt-mermaid-_r_5mf_ .entityBox{fill:rgb(222, 234, 251);stroke:rgb(83, 154, 248);}#chatgpt-mermaid-_r_5mf_ .relationshipLabelBox{fill:rgb(243, 243, 243);opacity:0.7;background-color:rgb(243, 243, 243);}#chatgpt-mermaid-_r_5mf_ .relationshipLabelBox rect{opacity:0.5;}#chatgpt-mermaid-_r_5mf_ .labelBkg{background-color:rgba(243, 243, 243, 0.5);}#chatgpt-mermaid-_r_5mf_ .edgeLabel{background-color:rgb(252, 252, 252);}#chatgpt-mermaid-_r_5mf_ .edgeLabel .label rect{fill:rgb(252, 252, 252);}#chatgpt-mermaid-_r_5mf_ .edgeLabel .label text{fill:rgb(13, 13, 13);}#chatgpt-mermaid-_r_5mf_ .edgeLabel .label{fill:rgb(83, 154, 248);font-size:14px;}#chatgpt-mermaid-_r_5mf_ .label{font-family:-apple-system-body,ui-sans-serif,-apple-system,system-ui,"Segoe UI",Helvetica,"Apple Color Emoji",Arial,sans-serif,"Segoe UI Emoji","Segoe UI Symbol";color:rgb(13, 13, 13);}#chatgpt-mermaid-_r_5mf_ .edge-pattern-dashed{stroke-dasharray:8,8;}#chatgpt-mermaid-_r_5mf_ .node rect,#chatgpt-mermaid-_r_5mf_ .node circle,#chatgpt-mermaid-_r_5mf_ .node ellipse,#chatgpt-mermaid-_r_5mf_ .node polygon{fill:rgb(222, 234, 251);stroke:rgb(83, 154, 248);stroke-width:1px;}#chatgpt-mermaid-_r_5mf_ .relationshipLine{stroke:rgb(143, 143, 143);stroke-width:1px;fill:none;}#chatgpt-mermaid-_r_5mf_ .marker{fill:none!important;stroke:rgb(143, 143, 143)!important;stroke-width:1;}#chatgpt-mermaid-_r_5mf_ [data-look=neo].labelBkg{background-color:rgba(243, 243, 243, 0.5);}#chatgpt-mermaid-_r_5mf_ .node .neo-node{stroke:rgb(83, 154, 248);}#chatgpt-mermaid-_r_5mf_ [data-look="neo"].node rect,#chatgpt-mermaid-_r_5mf_ [data-look="neo"].cluster rect,#chatgpt-mermaid-_r_5mf_ [data-look="neo"].node polygon{stroke:url(#chatgpt-mermaid-_r_5mf_-gradient);filter:drop-shadow( 1px 2px 2px rgba(185,185,185,1));}#chatgpt-mermaid-_r_5mf_ [data-look="neo"].swimlane.cluster rect{filter:none;}#chatgpt-mermaid-_r_5mf_ [data-look="neo"].node path{stroke:url(#chatgpt-mermaid-_r_5mf_-gradient);stroke-width:1px;}#chatgpt-mermaid-_r_5mf_ [data-look="neo"].node .outer-path{filter:drop-shadow( 1px 2px 2px rgba(185,185,185,1));}#chatgpt-mermaid-_r_5mf_ [data-look="neo"].node .neo-line path{stroke:rgb(83, 154, 248);filter:none;}#chatgpt-mermaid-_r_5mf_ [data-look="neo"].node circle{stroke:url(#chatgpt-mermaid-_r_5mf_-gradient);filter:drop-shadow( 1px 2px 2px rgba(185,185,185,1));}#chatgpt-mermaid-_r_5mf_ [data-look="neo"].node circle .state-start{fill:#000000;}#chatgpt-mermaid-_r_5mf_ [data-look="neo"].icon-shape .icon{fill:url(#chatgpt-mermaid-_r_5mf_-gradient);filter:drop-shadow( 1px 2px 2px rgba(185,185,185,1));}#chatgpt-mermaid-_r_5mf_ [data-look="neo"].icon-shape .icon-neo path{stroke:url(#chatgpt-mermaid-_r_5mf_-gradient);filter:drop-shadow( 1px 2px 2px rgba(185,185,185,1));}#chatgpt-mermaid-_r_5mf_ :root{--mermaid-font-family:-apple-system-body,ui-sans-serif,-apple-system,system-ui,"Segoe UI",Helvetica,"Apple Color Emoji",Arial,sans-serif,"Segoe UI Emoji","Segoe UI Symbol";}USERSTRIPSTRIP_MEMBERSTRIP_INVITATIONSTRIP_PLACESPLACESPLACE_SUGGESTIONSPLACE_VOTESITINERARY_DAYSITINERARY_ITEMSALBUMSMEDIAACTIVITIEShostsjoinshasreceivessendscontainsadded_tohassuggestedreceivescastscontainscontainshascontainsrecordsperforms
This is a conceptual relationship overview. Final foreign keys and optional relationships should be decided when implementing migrations.
14.2 PostGIS implementation
Use PostGIS for geographic operations.

Potential use cases:
- Search for places within a radius.
- Calculate distances.
- Find nearby trip locations.
- Filter recommendations geographically.
- Compare locations for route planning.
Add appropriate spatial indexes to location columns.

Use PostgreSQL EXPLAIN ANALYZE when optimizing complex geographic queries.
14.3 Database constraints
Enforce important integrity rules at the database level.

Examples:
- Unique email.
- Unique trip membership.
- Unique vote per user per suggestion.
- Unique trip place where duplicates are not allowed.
- Foreign key constraints.
- Appropriate status and nullability constraints.
Use database transactions for multi-step operations such as invitation acceptance and itinerary updates.
14.4 Indexing
Add indexes based on query patterns.

Examples:
- trips.host_id
- trips.status
- trip_members.trip_id
- trip_members.user_id
- trip_invitations.trip_id
- trip_invitations.invitee_email
- trip_invitations.status
- trip_places.trip_id
- place_votes.suggestion_id
- itinerary_days.trip_id
- itinerary_items.itinerary_day_id
- activities.trip_id
Add spatial indexes for PostGIS location columns.

Avoid adding indexes indiscriminately. Evaluate query patterns and execution plans.
15. Phase 14 — Background Jobs and Scheduled Tasks
Redis and Laravel Queue should be used consistently for operations that do not need to block an API request.
15.1 Background jobs
Initial job candidates:
Job	Purpose
SendInvitationEmail	Send invitation
SendNotification	Process notifications
ProcessMediaUpload	Process uploaded media
GenerateThumbnail	Generate image thumbnails
ProcessVideo	Handle video processing
SyncExternalPlaceData	Update selected external place information
15.2 Scheduled tasks
Use Laravel Scheduler for periodic work.

Initial tasks:
- Expire invitations.
- Clean up temporary upload files.
- Clean up abandoned media processing records.
- Send scheduled trip reminders.
- Perform periodic maintenance.
- Clean up expired cache or temporary data when appropriate.
15.3 Queue reliability
Configure:
- Retry attempts.
- Job timeout.
- Backoff strategy.
- Failed job storage.
- Queue monitoring.
- Worker restart after deployment.
Make important jobs idempotent. A job may be retried, so processing it twice should not unintentionally send duplicate invitations or create duplicate records.
16. Phase 15 — Security and API Validation
Before production, complete a dedicated security review.
16.1 Authentication and authorization
- Sanctum authentication.
- CSRF protection.
- Correct CORS origins.
- Secure cookies.
- Policy-based authorization.
- Rate limiting.
- Account status validation.
16.2 Request validation
Validate:
- Required fields.
- Data types.
- String lengths.
- Dates.
- Coordinates.
- File types.
- File sizes.
- Related record ownership.
- Trip membership.
- Business rules.
16.3 External integrations
- Keep Google API credentials on the backend where appropriate.
- Restrict Google API keys.
- Set timeouts for external HTTP requests.
- Handle provider errors gracefully.
- Implement reasonable retries.
- Cache expensive repeat requests.
- Log integration failures without leaking credentials.
16.4 Media security
- Validate uploaded file contents.
- Set upload limits.
- Use private storage where required.
- Use signed URLs or provider access controls when necessary.
- Enforce trip membership for private media.
17. Phase 16 — Testing Strategy
Testing should happen continuously throughout development, not just at the end.
17.1 Unit testing
Test individual business rules:
- Trip lifecycle transitions.
- Invitation expiration.
- Voting restrictions.
- Membership permissions.
- Itinerary validation.
- Ranking calculations.
17.2 Feature testing
Test complete API workflows:
- Registration and login.
- Trip creation.
- Invitation creation and acceptance.
- Adding participants.
- Adding places.
- Suggesting places.
- Voting.
- Itinerary management.
- Media uploads.
- Admin operations.
17.3 Integration testing
Test connections with:
- PostgreSQL.
- PostGIS.
- Redis.
- Google Places.
- Google Routes.
- Object storage.
- Email provider.
Mock external services in most automated tests. Maintain separate integration tests for actual provider connectivity.
17.4 Important edge cases
Pay particular attention to:
1. A user accepts an invitation after the trip is completed.
2. Two users accept the same invitation concurrently.
3. A user attempts to join the same trip twice.
4. A non-member attempts to vote.
5. A member attempts to modify another trip.
6. A completed trip receives an itinerary update request.
7. Google Places returns an error.
8. Redis becomes unavailable.
9. A media upload succeeds but background processing fails.
10. An invitation notification job is retried.
18. Phase 17 — Production Deployment
Once the application is stable locally, prepare the production environment.
18.1 Production infrastructure
Deploy:
- Nginx.
- Laravel PHP-FPM.
- PostgreSQL + PostGIS.
- Redis.
- Queue worker.
- Scheduler.
You can start with Docker Compose on a VPS.

There is no immediate need to introduce Kubernetes for the initial version. Docker Compose is sufficient for a small deployment and reduces infrastructure complexity.
18.2 Production checklist
Application
- APP_ENV=production
- APP_DEBUG=false
- Production APP_KEY
- Correct APP_URL
- Secure CORS configuration
- Correct Sanctum domains
Nginx
- HTTPS.
- Correct reverse proxy configuration.
- Appropriate upload limits.
- Request timeouts.
- Access and error logs.
Database
- Persistent PostgreSQL volume.
- PostGIS enabled.
- Regular backups.
- Restricted network access.
- Strong credentials.
Redis
- Restricted network access.
- Appropriate persistence policy.
- Memory management.
- Queue reliability configuration.
Queue and scheduler
- Queue worker running.
- Scheduler running.
- Failed jobs monitored.
- Workers restarted after deployments.
Storage
- Object storage configured.
- Private files protected.
- Media upload limits enforced.
Monitoring
- Application logs.
- Nginx logs.
- Database health.
- Redis health.
- Queue health.
- Error monitoring.
18.3 Backup strategy
Set up:
- Regular PostgreSQL backups.
- Backup retention policy.
- Off-server backup storage.
- Periodic restoration testing.
- Object storage retention or recovery strategy.
A backup is only useful if you have tested that it can be restored.
19. Recommended Development Order
This is the sequence I recommend following. It keeps infrastructure and dependencies in the right order.
1. Project foundation and Docker
   
   Laravel initialization, PHP-FPM, Nginx, PostgreSQL + PostGIS, Redis, Docker Compose, volumes, networks, queue worker, scheduler, health checks.
2. Laravel application foundation
   
   Modular architecture, Shared folder, API versioning, response conventions, exception handling, logging, Sanctum, CORS, testing setup.
3. Identity and Users
   
   Registration, login, logout, email verification, profile management, account status.
4. Trips and Membership
   
   Trip CRUD, lifecycle, host permissions, membership management, trip access policies.
5. Invitations
   
   Invitation creation, expiration, acceptance, rejection, revocation, email notifications.
6. Places and Destination Discovery
   
   Google Places integration, place search, place details, manual places, saved trip places.
7. Suggestions and Voting
   
   Place suggestions, approval rules, voting, ranking, proximity calculations.
8. Itinerary
   
   Itinerary days, activities, place assignment, ordering, schedule management.
9. Maps and Routes
   
   Google Routes integration, route calculations, distance, duration, caching.
10. Albums and Media
    
    Album management, uploads, object storage, thumbnails, background processing.
11. Notifications and Activity
    
    Database notifications, email notifications, activity history, audit records.
12. Platform Admin
    
    Admin authorization, dashboard endpoints, user management, trip moderation, reports, settings, audit logs.
13. Optimization and Production Deployment
    
    Database indexing, PostGIS optimization, security review, testing, backups, monitoring, deployment.
20. Final Backend Infrastructure Summary
Wayfare backend stack
Nginx

Reverse proxy
PHP-FPM + Laravel

Application runtime and business logic
PostgreSQL + PostGIS

Relational and geospatial database
Redis

Cache, queues and temporary data
Docker + Docker Compose

Containerization and orchestration
Google Maps Platform

Places and Routes integration
My architectural recommendations
There are a few decisions I would make early to avoid unnecessary refactoring later:

1. Use PostGIS from the beginning. Wayfare's location-based functionality is central to the product. Avoid implementing geographic calculations as simple latitude/longitude comparisons when PostGIS can handle them more accurately and efficiently.

2. Keep the Laravel modular monolith. Your initial scale does not justify microservices. Keep modules independent internally while sharing the same application and database.

3. Use Redis for queues and cache, but not permanent business data. PostgreSQL remains the source of truth.

4. Separate the queue worker and scheduler containers. They can reuse the Laravel image but should have independent processes and restart policies.

5. Keep Google integrations behind backend services. This prevents Google API logic from spreading throughout your business modules and makes future provider changes easier.

6. Treat trip lifecycle and permissions as core business rules. Enforce them in the backend, not just through frontend controls.

7. Use object storage for media. Do not store large photos and videos in PostgreSQL or depend on a container's local filesystem.

8. Do not introduce Kubernetes yet. Start with Docker Compose on a VPS, then evaluate Kubernetes when deployment complexity or scaling requirements justify it.

The first implementation milestone should be Phase 1: a fully functioning Docker environment with Nginx, Laravel PHP-FPM, PostgreSQL/PostGIS, Redis, a queue worker, and a scheduler. Once all six services are verified, move to the Laravel application foundation and Identity module.