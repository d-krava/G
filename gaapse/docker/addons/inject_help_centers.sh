#!/bin/sh
#
# Overlay online help from a help-centers Git repo (centers/<slug>/help.md + images/).
# Falls back to bundled content/help when the fetch or folder is missing (Lando / offline).
#
# Prefers GitLab's path-scoped repository archive (one slug, no git history),
# then falls back to a shallow git clone. Used by the Docker builder/compositor
# stages and by Lando (`lando help-sync`).
#
# HELP_CENTERS_GIT_URL, HELP_CENTERS_GIT_REF (branch, tag, or SHA),
# HELP_CENTERS_SLUG (default gaapse), HELP_CENTERS_ENABLED (default true).
#
# Usage: inject_help_centers.sh [APP_ROOT]
#

# SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
#
# SPDX-License-Identifier: Apache-2.0

set -eu

APP_ROOT="${1:-.}"
# Help is not stored in the GAAPSE checkout. Create the tree before fetch so a
# missing content/ in the build context is not required, and so a failed fetch
# still leaves a directory for the image COPY.
mkdir -p "${APP_ROOT}/content/help/images" "${APP_ROOT}/public/help/images"

HELP_CENTERS_GIT_URL="${HELP_CENTERS_GIT_URL:-https://gitlab.girondenumerique.fr/GirNumOpenSource/help-centers.git}"
HELP_CENTERS_GIT_REF="${HELP_CENTERS_GIT_REF:-main}"
HELP_CENTERS_SLUG="${HELP_CENTERS_SLUG:-gaapse}"

env_bool() {
    value="$(printf '%s' "$1" | tr '[:upper:]' '[:lower:]')"
    case "${value}" in
        1 | true | yes | on) return 0 ;;
        0 | false | no | off) return 1 ;;
        *) return 0 ;;
    esac
}

validate_slug() {
    case "$1" in
        *[!a-zA-Z0-9_-]* | '' | */* | *..*)
            echo "Invalid HELP_CENTERS_SLUG: $1" >&2
            return 1
            ;;
    esac
    return 0
}

sync_images() {
    image_src="$1"
    image_dest="$2"
    mkdir -p "${image_dest}"
    find "${image_dest}" \( -type f -o -type l \) ! -name '.gitkeep' -delete
    if [ -d "${image_src}" ]; then
        cp -a "${image_src}/." "${image_dest}/"
    fi
}

keep_bundled() {
    echo "$1" >&2
    mkdir -p "${APP_ROOT}/public/help/images"
    if [ -d "${APP_ROOT}/content/help/images" ]; then
        sync_images "${APP_ROOT}/content/help/images" "${APP_ROOT}/public/help/images"
    fi
}

gitlab_token() {
    if [ -f /run/secrets/gitlab_token ]; then
        cat /run/secrets/gitlab_token
    elif [ -n "${GITLAB_TOKEN:-}" ]; then
        printf '%s' "${GITLAB_TOKEN}"
    elif [ -n "${CI_JOB_TOKEN:-}" ]; then
        printf '%s' "${CI_JOB_TOKEN}"
    fi
}

authenticated_clone_url() {
    token="$(gitlab_token)"
    if [ -n "${token}" ]; then
        printf '%s' "${HELP_CENTERS_GIT_URL}" | sed "s#https://#https://gitlab-ci-token:${token}@#"
    else
        printf '%s' "${HELP_CENTERS_GIT_URL}"
    fi
}

# Print GitLab API project base: https://host/api/v4/projects/group%2Fproject
gitlab_api_project_url() {
    stripped="$(printf '%s' "${HELP_CENTERS_GIT_URL}" | sed -e 's/\.git$//' -e 's|/*$||')"
    host=""
    project=""
    rest=""
    scheme="https"

    case "${stripped}" in
        https://* | http://*)
            scheme="${stripped%%://*}"
            rest="${stripped#*://}"
            host="${rest%%/*}"
            project="${rest#*/}"
            ;;
        git@*:*)
            host="$(printf '%s' "${stripped}" | sed 's/^git@//; s/:.*//')"
            project="$(printf '%s' "${stripped}" | sed 's/^git@[^:]*://')"
            ;;
        ssh://git@*/*)
            rest="${stripped#ssh://git@}"
            host="${rest%%/*}"
            project="${rest#*/}"
            ;;
        *)
            return 1
            ;;
    esac

    if [ -z "${host}" ] || [ -z "${project}" ] || [ "${project}" = "${rest:-}" ]; then
        return 1
    fi

    encoded="$(printf '%s' "${project}" | sed 's|/|%2F|g')"
    printf '%s://%s/api/v4/projects/%s' "${scheme}" "${host}" "${encoded}"
}

# Resolve centers/<slug>/help.md.
help_source_dir() {
    checkout_root="$1"
    slug="$2"
    if [ -f "${checkout_root}/centers/${slug}/help.md" ]; then
        printf '%s\n' "${checkout_root}/centers/${slug}"
        return 0
    fi
    return 1
}

inject_from_checkout() {
    slug="$1"
    checkout_root="$2"
    help_src="$(help_source_dir "${checkout_root}" "${slug}")" || {
        echo "help-centers has no centers/${slug}/help.md, keeping bundled content/help" >&2
        return 1
    }
    label="${help_src#"${checkout_root}/"}"

    mkdir -p "${APP_ROOT}/content/help/images" "${APP_ROOT}/public/help/images"
    cp "${help_src}/help.md" "${APP_ROOT}/content/help/help.md"
    sync_images "${help_src}/images" "${APP_ROOT}/content/help/images"
    sync_images "${help_src}/images" "${APP_ROOT}/public/help/images"
    echo "Injected online help from help-centers (${label}/, ref ${HELP_CENTERS_GIT_REF})"
}

# Copy centers/<slug> out of a GitLab archive extract into dest/centers/<slug>/.
assemble_slug_from_extract() {
    extract_dir="$1"
    dest="$2"
    slug="$3"
    help_md="$(find "${extract_dir}" -type f -path "*/centers/${slug}/help.md" 2>/dev/null | head -n 1 || true)"
    if [ -z "${help_md}" ]; then
        return 1
    fi
    mkdir -p "${dest}/centers/${slug}"
    cp -a "$(dirname "${help_md}")/." "${dest}/centers/${slug}/"
}

curl_archive() {
    archive_file="$1"
    api_base="$2"
    archive_path="$3"
    shift 3
    curl -fsSL -G "$@" \
        --data-urlencode "sha=${HELP_CENTERS_GIT_REF}" \
        --data-urlencode "path=${archive_path}" \
        --data-urlencode "include_lfs_blobs=true" \
        "${api_base}/repository/archive.tar.gz" \
        -o "${archive_file}"
}

# Download one path-scoped archive. Unauthenticated first, then token headers.
download_archive() {
    archive_file="$1"
    api_base="$2"
    archive_path="$3"
    token="$4"
    rm -f "${archive_file}"

    if curl_archive "${archive_file}" "${api_base}" "${archive_path}"; then
        return 0
    fi
    if [ -z "${token}" ]; then
        return 1
    fi

    rm -f "${archive_file}"
    if [ -n "${CI_JOB_TOKEN:-}" ]; then
        if curl_archive "${archive_file}" "${api_base}" "${archive_path}" -H "JOB-TOKEN: ${token}"; then
            return 0
        fi
    fi

    rm -f "${archive_file}"
    if curl_archive "${archive_file}" "${api_base}" "${archive_path}" -H "PRIVATE-TOKEN: ${token}"; then
        return 0
    fi

    rm -f "${archive_file}"
    curl_archive "${archive_file}" "${api_base}" "${archive_path}" -H "JOB-TOKEN: ${token}"
}

fetch_archive() {
    extract_dir="$1"
    archive_file="$2"
    if ! command -v curl >/dev/null 2>&1 || ! command -v tar >/dev/null 2>&1; then
        return 1
    fi
    api_base="$(gitlab_api_project_url)" || return 1
    token="$(gitlab_token)"

    archive_path="centers/${HELP_CENTERS_SLUG}"
    if ! download_archive "${archive_file}" "${api_base}" "${archive_path}" "${token}"; then
        rm -f "${archive_file}"
        return 1
    fi
    if ! tar -tzf "${archive_file}" >/dev/null 2>&1; then
        return 1
    fi
    mkdir -p "${extract_dir}"
    tar -xzf "${archive_file}" -C "${extract_dir}"
    echo "Fetched help-centers archive (${archive_path}/, ref ${HELP_CENTERS_GIT_REF})"
}

clone_help_centers() {
    dest="$1"
    clone_url="$(authenticated_clone_url)"
    GIT_TERMINAL_PROMPT=0
    export GIT_TERMINAL_PROMPT

    if command -v git-lfs >/dev/null 2>&1; then
        git lfs install --skip-repo >/dev/null 2>&1 || true
    fi

    rm -rf "${dest}"
    if git clone --depth 1 --branch "${HELP_CENTERS_GIT_REF}" "${clone_url}" "${dest}"; then
        :
    else
        rm -rf "${dest}"
        if ! git clone --depth 1 "${clone_url}" "${dest}"; then
            rm -rf "${dest}"
            git clone "${clone_url}" "${dest}"
        fi
        git -C "${dest}" fetch --depth 1 origin "${HELP_CENTERS_GIT_REF}"
        git -C "${dest}" checkout FETCH_HEAD
    fi

    if command -v git-lfs >/dev/null 2>&1; then
        git -C "${dest}" lfs pull >/dev/null 2>&1 || true
    fi
    echo "Cloned help-centers (depth 1, ref ${HELP_CENTERS_GIT_REF})"
}

if ! validate_slug "${HELP_CENTERS_SLUG}"; then
    exit 1
fi

if ! env_bool "${HELP_CENTERS_ENABLED:-true}"; then
    keep_bundled "HELP_CENTERS_ENABLED is false, skipping help-centers fetch (bundled content/help only)"
    exit 0
fi

tmp="$(mktemp -d)"
# shellcheck disable=SC2064
trap 'rm -rf "${tmp}"' EXIT

tree="${tmp}/help-centers"
fetched=0

if fetch_archive "${tmp}/extract" "${tmp}/help.tar.gz" \
    && assemble_slug_from_extract "${tmp}/extract" "${tree}" "${HELP_CENTERS_SLUG}"; then
    fetched=1
fi

if [ "${fetched}" -eq 0 ]; then
    echo "Help-centers archive unavailable, falling back to git clone" >&2
    if ! command -v git >/dev/null 2>&1; then
        keep_bundled "git is not available, using bundled content/help"
        exit 0
    fi
    if ! clone_help_centers "${tree}"; then
        keep_bundled "Could not fetch help-centers (ref ${HELP_CENTERS_GIT_REF}), using bundled content/help"
        exit 0
    fi
fi

if ! inject_from_checkout "${HELP_CENTERS_SLUG}" "${tree}"; then
    mkdir -p "${APP_ROOT}/public/help/images"
    if [ -d "${APP_ROOT}/content/help/images" ]; then
        sync_images "${APP_ROOT}/content/help/images" "${APP_ROOT}/public/help/images"
    fi
fi
