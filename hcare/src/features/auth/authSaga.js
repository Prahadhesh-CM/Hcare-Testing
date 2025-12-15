import { call, put, takeLatest } from "redux-saga/effects";
import api, { getData } from "../../api/client";
import {
  loginStart,
  loginSuccess,
  loginFailure,
} from "./authSlice";

// API call to get all users
function* loginSaga(action) {
  try {
    const { email, password, role } = action.payload;

    // 1) Fetch all users from API
    console.log("Saga: Fetching users...");
    const users = yield call(getData, "/users");
    console.log("Saga: Users fetched:", users);

    if (!Array.isArray(users)) {
      console.error("USERS RESPONSE:", users);
      yield put(loginFailure("User database not found"));
      return;
    }


    // 2) Match user with email + password + role
    const found = users.find(
      (u) =>
        u.email?.toLowerCase() === email?.toLowerCase() &&
        u.password === password &&
        u.role === role
    );

    console.log("Saga: Found user:", found);

    if (!found) {
      console.warn("Saga: User not found or password mismatch");
      yield put(loginFailure("Invalid credentials"));
      return;
    }

    // 3) Generate JWT token via Server
    console.log("Saga: Requesting server token...");
    const response = yield call([api, api.post], "/login", { user: found });
    console.log("Saga: Token response:", response.data);
    const token = response.data.token;

    // 4) SUCCESS - Pass both user and token
    yield put(loginSuccess({ user: found, token }));
  } catch (err) {
    console.error("Saga: Login Error:", err);
    yield put(loginFailure("Login failed"));
  }
}

export default function* authRootSaga() {
  yield takeLatest(loginStart.type, loginSaga);
}
