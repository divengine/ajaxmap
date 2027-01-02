/**
 *
 * Client side
 *
 * This program is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License as published by the Free Software
 * Foundation.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT
 * ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS
 * FOR A PARTICULAR PURPOSE. See the GNU General Public License for more
 * details.
 *
 * You should have received a copy of the GNU General Public License along with
 * this program as the file LICENSE.txt; if not, please see
 * http://www.gnu.org/licenses/gpl.txt.
 *
 * @author Rafa Rodriguez <rafageist@hotmail.com>
 * @link https://divengine.org
 * @version 2.0.0
 */

var DIV_AJAX_MAPPING_ACCESS_DENIED_HOST = "DIV_AJAX_MAPPING_ACCESS_DENIED_HOST";
var DIV_AJAX_MAPPING_ACCESS_DENIED_USER = "DIV_AJAX_MAPPING_ACCESS_DENIED_USER";
var DIV_AJAX_MAPPING_LOGIN_SUCCESSFUL = "DIV_AJAX_MAPPING_LOGIN_SUCCESSFUL";
var DIV_AJAX_MAPPING_LOGIN_FAILED = "DIV_AJAX_MAPPING_LOGIN_FAILED";
var DIV_AJAX_MAPPING_LOGOUT_SUCCESSFUL = "DIV_AJAX_MAPPING_LOGOUT_SUCCESSFUL";
var DIV_AJAX_MAPPING_METHOD_EXECUTED = "DIV_AJAX_MAPPING_METHOD_EXECUTED";
var DIV_AJAX_MAPPING_METHOD_NOT_EXISTS = "DIV_AJAX_MAPPING_METHOD_NOT_EXISTS";
var DIV_AJAX_MAPPING_BAD_REQUEST = "DIV_AJAX_MAPPING_BAD_REQUEST";

/*
 * How to use?
 *
 * var client = new ajaxmap("http://example.com/server.php");
 * var persons = client.Company.getEmployees();
 * var companyPhone = client.Company.phone;
 * var enterprise = client.getEnterprise();
 *
 * Calls are synchronous, as in 1.x. The mapping and every answer are JSON, read with
 * JSON.parse: nothing the server sends is evaluated. A call that the server refuses
 * returns its DIV_AJAX_MAPPING_* constant, as in 1.x.
 */

var ajaxmap = function (server) {

    var self = this;

    /* Names that must not become properties of the client */
    var reserved = {"__proto__": true, "constructor": true, "prototype": true};

    /**
     * Send a request and read its JSON answer.
     * With a payload it is a POST of JSON with the X-Ajaxmap header, as the server requires.
     *
     * @param {string} url
     * @param {Object} [payload]
     * @returns {*} the answer, or null when it is empty or not JSON
     */
    this.request = function (url, payload) {
        var xhr = new XMLHttpRequest();
        var post = typeof payload !== 'undefined';

        xhr.open(post ? "POST" : "GET", url, false);
        if (post) {
            xhr.setRequestHeader('Content-Type', 'application/json; charset=UTF-8');
            xhr.setRequestHeader('X-Ajaxmap', '2');
            xhr.send(JSON.stringify(payload));
        } else {
            xhr.send();
        }

        if (!xhr.responseText) {
            return null;
        }

        try {
            return JSON.parse(xhr.responseText);
        } catch (e) {
            return null;
        }
    };

    /**
     * Call a remote PHP method
     *
     * @param {string} server
     * @param {string} method
     * @param {Object} params the arguments, by parameter name
     * @returns {*} the result, or a DIV_AJAX_MAPPING_* constant when the server refused the call
     */
    this.call = function (server, method, params) {
        var answer = this.request(server + "?execute=" + encodeURIComponent(method), {args: params || {}});

        if (answer === null || typeof answer !== 'object') {
            return null;
        }
        if (typeof answer.error === 'string') {
            return answer.error;
        }

        return typeof answer.result === 'undefined' ? null : answer.result;
    };

    /**
     * Login on server: the credentials go in the body, not in the URL
     *
     * @param {string} server
     * @param {string} username
     * @param {string} password
     */
    this.login = function (server, username, password) {
        var answer = this.request(server + "?login", {username: String(username), password: String(password)});

        if (answer === null || typeof answer !== 'object' || typeof answer.result !== 'string') {
            return DIV_AJAX_MAPPING_LOGIN_FAILED;
        }

        return answer.result;
    };

    /**
     * Logout on server
     *
     * @param {string} server
     */
    this.logout = function (server) {
        var answer = this.request(server + "?logout", {});

        return answer !== null && typeof answer === 'object' ? answer.result : null;
    };

    /**
     * A JavaScript function that calls a remote method
     */
    var remote = function (method) {
        if (method.complex) {
            return function (params) {
                return self.call(server, method.key, params);
            };
        }

        return function () {
            var params = {};
            for (var i = 0; i < method.params.length; i++) {
                params[method.params[i]] = arguments[i];
            }

            return self.call(server, method.key, params);
        };
    };

    if (typeof server !== 'undefined') {

        // Call to server for retrieving the PHP mapping
        var mapping = this.request(server + "?mapping");

        if (mapping !== null && typeof mapping === 'object') {
            var methods = Array.isArray(mapping.methods) ? mapping.methods : [];

            // Add methods to this instance: functions, and objects for the classes
            for (var i = 0; i < methods.length; i++) {
                var method = methods[i];
                if (!method || typeof method.key !== 'string' || typeof method.name !== 'string'
                    || reserved[method.name] || (method.class && reserved[method.class])) {
                    continue;
                }
                method.params = Array.isArray(method.params) ? method.params : [];

                if (method.class) {
                    if (typeof this[method.class] !== 'object' || this[method.class] === null) {
                        this[method.class] = {__server: server};
                    }
                    this[method.class][method.name] = remote(method);
                } else {
                    this[method.name] = remote(method);
                }
            }

            // Add data: the data of a class joins its object
            var data = mapping.data && typeof mapping.data === 'object' ? mapping.data : {};
            for (var key in data) {
                if (!Object.prototype.hasOwnProperty.call(data, key) || reserved[key]) {
                    continue;
                }
                var value = data[key];
                if (typeof this[key] === 'object' && this[key] !== null
                    && value !== null && typeof value === 'object' && !Array.isArray(value)) {
                    for (var field in value) {
                        if (Object.prototype.hasOwnProperty.call(value, field) && !reserved[field]) {
                            this[key][field] = value[field];
                        }
                    }
                } else {
                    this[key] = value;
                }
            }
        }
    }

    // Add some necessary properties and methods

    /* Server address */
    this.__server = server;

    /* Login on server */
    this.__login = function (username, password) {
        return this.login(this.__server, username, password);
    };

    /* Logout on server */
    this.__logout = function () {
        return this.logout(this.__server);
    };
};

if (typeof module !== 'undefined' && module.exports) {
    module.exports = {ajaxmap: ajaxmap};
}
