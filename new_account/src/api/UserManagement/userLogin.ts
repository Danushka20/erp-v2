import api from "../apiClient";

export const login = async (data: { email: string; password: string }) => {
  try {
    const response = await api.post("/login", data);
    const token = response.data.access_token || response.data.token;

    if (token) {
      localStorage.setItem("token", token); // persist token
    }

    return { ...response.data, access_token: token };
  } catch (error: any) {
    console.error(error.response?.data || error);
    throw error;
  }
};

export const logout = async () => {
  try {
    const response = await api.post("/logout");

    localStorage.removeItem("token");
    return response.data;
  } catch (error: any) {
    console.error(error.response?.data || error);
    throw error;
  }
};


